<?php
declare(strict_types=1);
namespace Carnet;

/*
 * Le relevé d'un récit qui a une position : météo et mer (Open-Meteo), escale (OpenStreetMap), heure à bord (calculée ici).
 * Il se fait après l'envoi, en tâche de fond, et reste rangé avec le récit : un service muet ne retarde ni n'empêche rien.
 * La position part arrondie, à dix kilomètres pour la météo et à un kilomètre pour l'escale.
 */
const PORT_PROCHE = 2.5;

/** Ce qui situe le bateau (heure à bord, escale) suit la même règle que le trajet. */
function trajet_visible(): bool { return est_equipage() || (bool)get_option('carnet_trajet_public'); }

/** @return array{0: float, 1: float}|null */
function position(int $id): ?array
{
    $p = explode(',', (string)get_post_meta($id, '_carnet_position', true));
    return count($p) === 2 && is_numeric($p[0]) && is_numeric($p[1]) ? [(float)$p[0], (float)$p[1]] : null;
}

/** Le lieu et l'heure auxquels un relevé correspond : s'ils changent, il est à refaire. */
function repere(\WP_Post $p, array $pos): string { return sprintf('%.2F,%.2F,%d', $pos[0], $pos[1], round((int)get_post_time('U', true, $p) / HOUR_IN_SECONDS)); }

function lire_releve(\WP_Post $p): array
{
    $r = get_post_meta($p->ID, '_carnet_releve', true);
    $pos = position($p->ID);
    return is_array($r) && $pos && ($r['pour'] ?? '') === repere($p, $pos) ? $r : [];
}

function demander_releve(int $id): void
{
    $p = get_post($id);
    if (!$p || $p->post_type !== 'post' || !in_array($p->post_status, ['publish', 'private'], true) || !position($id)) return;
    $r = lire_releve($p);
    if (!isset($r['meteo'], $r['mer'], $r['lieu']) && !wp_next_scheduled('carnet_releve', [$id])) wp_schedule_single_event(time(), 'carnet_releve', [$id]);
}
add_action('save_post_post', __NAMESPACE__ . '\\demander_releve');
add_action('carnet_releve', __NAMESPACE__ . '\\relever');

/* Une fois par jour, on reprend quelques récits restés sans relevé. */
add_action('carnet_menage', function (): void {
    foreach (get_posts(['numberposts' => 10, 'post_status' => ['publish', 'private'], 'meta_query' => [['key' => '_carnet_position'], ['key' => '_carnet_releve_fini', 'compare' => 'NOT EXISTS']]]) as $p) demander_releve($p->ID);
});

function relever(int $id): void
{
    $p = get_post($id);
    $pos = $p ? position($id) : null;
    if (!$pos) return;
    $r = lire_releve($p) ?: ['pour' => repere($p, $pos), 'essais' => 0];
    $quand = (int)get_post_time('U', true, $p);
    if (!isset($r['meteo'])) $r['meteo'] = relever_meteo($pos, $quand);
    if (!isset($r['mer'])) $r['mer'] = relever_mer($pos, $quand);
    if (!isset($r['lieu'])) $r['lieu'] = relever_lieu($pos);
    if (isset($r['lieu'])) $r['fuseau'] = fuseau($pos, $r['lieu']);
    $r['essais']++;
    update_post_meta($id, '_carnet_releve', wp_slash($r));
    if (isset($r['meteo'], $r['mer'], $r['lieu'])) update_post_meta($id, '_carnet_releve_fini', 1);
    else {
        delete_post_meta($id, '_carnet_releve_fini');
        if ($r['essais'] < 6) wp_schedule_single_event(time() + $r['essais'] * HOUR_IN_SECONDS, 'carnet_releve', [$id]);
    }
}

/** Null : le service n'a pas répondu, on réessaiera. */
function interroger(string $url, array $q): ?array
{
    $r = wp_safe_remote_get($url . '?' . http_build_query($q), ['timeout' => 8, 'limit_response_size' => 512 * KB_IN_BYTES, 'user-agent' => 'carnet-equipage/' . VERSION . ' (carnet de voyage, WordPress)']);
    if (is_wp_error($r) || wp_remote_retrieve_response_code($r) !== 200) return null;
    $d = json_decode((string)wp_remote_retrieve_body($r), true);
    return is_array($d) ? $d : null;
}

/** Les valeurs d'une heure donnée, chez Open-Meteo. @return array<string, float|null>|null */
function heure_meteo(string $url, array $pos, int $quand, array $q): ?array
{
    $h = gmdate('Y-m-d\TH:00', (int)round($quand / HOUR_IN_SECONDS) * HOUR_IN_SECONDS);
    $d = interroger($url, ['latitude' => round($pos[0], 1), 'longitude' => round($pos[1], 1), 'timeformat' => 'unixtime', 'cell_selection' => 'sea', 'start_hour' => $h, 'end_hour' => $h] + $q);
    if (!is_array($d['hourly'] ?? null)) return null;
    return array_map(fn($v): ?float => is_numeric($v[0] ?? null) ? (float)$v[0] : null, $d['hourly']);
}

/** Tableau vide : le service a répondu, mais n'a rien pour cet endroit ou cette date. */
function relever_meteo(array $pos, int $quand): ?array
{
    if ($quand < gmmktime(0, 0, 0, 1, 2, 2022)) return [];
    $hote = $quand > time() - 80 * DAY_IN_SECONDS ? 'api' : 'historical-forecast-api';
    $h = heure_meteo("https://$hote.open-meteo.com/v1/forecast", $pos, $quand, ['hourly' => 'temperature_2m,weather_code,wind_speed_10m,wind_gusts_10m,wind_direction_10m', 'wind_speed_unit' => 'kn']);
    if ($h === null) return null;
    return isset($h['temperature_2m'], $h['wind_speed_10m']) ? ['air' => $h['temperature_2m'], 'ciel' => $h['weather_code'] ?? null, 'vent' => $h['wind_speed_10m'], 'rafales' => $h['wind_gusts_10m'] ?? null, 'de' => $h['wind_direction_10m'] ?? null] : [];
}

function relever_mer(array $pos, int $quand): ?array
{
    if ($quand < gmmktime(0, 0, 0, 1, 2, 2022)) return [];
    $h = heure_meteo('https://marine-api.open-meteo.com/v1/marine', $pos, $quand, ['hourly' => 'wave_height,wave_period,swell_wave_height,swell_wave_direction,sea_surface_temperature']);
    if ($h === null) return null;
    return isset($h['wave_height']) ? ['vagues' => $h['wave_height'], 'periode' => $h['wave_period'] ?? null, 'houle' => $h['swell_wave_height'] ?? null, 'de' => $h['swell_wave_direction'] ?? null, 'eau' => $h['sea_surface_temperature'] ?? null] : [];
}

/** Le port de plaisance le plus proche et la commune. Tableau vide : au large. Deux demandes au plus, une par seconde comme le veut OpenStreetMap. */
function relever_lieu(array $pos): ?array
{
    [$lat, $lon] = [round($pos[0], 2), round($pos[1], 2)];
    $q = ['format' => 'jsonv2', 'addressdetails' => 1, 'extratags' => 1, 'accept-language' => 'fr'];
    sleep(1);
    $v = interroger('https://nominatim.openstreetmap.org/reverse', $q + ['zoom' => 14, 'lat' => $lat, 'lon' => $lon]);
    if ($v === null) return null;
    if (!is_array($v['address'] ?? null)) return [];
    $a = $v['address'];
    $l = ['ville' => (string)($a['city'] ?? $a['town'] ?? $a['village'] ?? $a['municipality'] ?? $a['hamlet'] ?? $a['island'] ?? ''), 'pays' => (string)($a['country'] ?? ''), 'cc' => (string)($a['country_code'] ?? '')];
    sleep(1);
    $dx = .04 / max(.1, cos(deg2rad($lat)));
    $ports = interroger('https://nominatim.openstreetmap.org/search', $q + ['amenity' => 'marina', 'viewbox' => implode(',', [$lon - $dx, $lat - .04, $lon + $dx, $lat + .04]), 'bounded' => 1, 'limit' => 20]);
    if ($ports === null) return null;
    $mieux = PORT_PROCHE;
    foreach ($ports as $o) {
        if (!is_array($o) || ($o['type'] ?? '') !== 'marina' || empty($o['name']) || !is_numeric($o['lat'] ?? null) || !is_numeric($o['lon'] ?? null)) continue;
        $d = distance($pos, [(float)$o['lat'], (float)$o['lon']]);
        if ($d >= $mieux) continue;
        $mieux = $d;
        $t = (array)($o['extratags'] ?? []);
        $l['port'] = array_map('sanitize_text_field', array_filter([
            'cle' => preg_replace('/\W/', '', ($o['osm_type'] ?? '') . ($o['osm_id'] ?? '')), 'nom' => (string)$o['name'],
            'vhf' => (string)($t['vhf'] ?? $t['vhf_channel'] ?? $t['seamark:harbour:communication:channel'] ?? ''), 'places' => (string)($t['capacity'] ?? ''),
            'tel' => (string)($t['phone'] ?? $t['contact:phone'] ?? ''), 'site' => esc_url_raw((string)($t['website'] ?? $t['contact:website'] ?? ''), ['http', 'https']),
        ]));
    }
    return $l;
}

/** En kilomètres. */
function distance(array $a, array $b): float
{
    [$la, $lb] = [deg2rad($a[0]), deg2rad($b[0])];
    return 6371 * 2 * asin(min(1, sqrt(sin(($lb - $la) / 2) ** 2 + cos($la) * cos($lb) * sin(deg2rad($b[1] - $a[1]) / 2) ** 2)));
}

/** À terre, un fuseau du pays, celui dont la ville de référence est la plus proche ; au large, le fuseau nautique, en heures entières. */
function fuseau(array $pos, array $lieu): string
{
    // OpenStreetMap range ces terres sous le code de leur État.
    $loin = ['FR' => 'GP MQ GF RE YT PM BL MF NC PF WF TF', 'NL' => 'AW CW SX BQ', 'US' => 'PR VI GU AS MP', 'DK' => 'FO GL', 'NO' => 'SJ', 'FI' => 'AX', 'AU' => 'NF CX CC'];
    $cc = strtoupper((string)($lieu['cc'] ?? ''));
    $mieux = INF; $nom = '';
    if (preg_match('/^[A-Z]{2}$/', $cc)) foreach (array_filter([$cc, ...explode(' ', $loin[$cc] ?? '')]) as $c) foreach (\DateTimeZone::listIdentifiers(\DateTimeZone::PER_COUNTRY, $c) as $z) {
        $o = (new \DateTimeZone($z))->getLocation();
        $d = $o ? distance($pos, [$o['latitude'], $o['longitude']]) : INF;
        if ($d < $mieux) [$mieux, $nom] = [$d, $z];
    }
    return $nom ?: sprintf('%+03d:00', (int)round($pos[1] / 15));
}

/** « 21 h 05 à bord », avec la date si ce n'est pas celle du site. */
function heure_a_bord(\WP_Post $p): string
{
    $r = lire_releve($p);
    if (empty($r['fuseau']) || !trajet_visible()) return '';
    try { $z = new \DateTimeZone($r['fuseau']); } catch (\Exception) { return ''; }
    $u = (int)get_post_time('U', true, $p);
    $jour = wp_date('Y-m-d', $u, $z) === get_the_date('Y-m-d', $p) ? '' : wp_date('j F, ', $u, $z);
    return $jour . wp_date('G \h i', $u, $z) . ' à bord';
}

function force_vent(float $noeuds): int
{
    $noeuds = round($noeuds);
    foreach ([1, 4, 7, 11, 17, 22, 28, 34, 41, 48, 56, 64] as $f => $n) if ($noeuds < $n) return $f;
    return 12;
}
function rose(float $deg): string { return ['nord', 'nord-est', 'est', 'sud-est', 'sud', 'sud-ouest', 'ouest', 'nord-ouest'][(int)round($deg / 45) % 8]; }
function de(string $r): string { return (preg_match('/^[eo]/', $r) ? "d'" : 'de ') . $r; }

function ciel(?float $code): string
{
    foreach ([0 => 'ciel clair', 1 => 'peu nuageux', 2 => 'nuageux', 3 => 'couvert', 48 => 'brouillard', 57 => 'bruine', 67 => 'pluie', 77 => 'neige', 82 => 'averses', 86 => 'averses de neige', 99 => 'orage'] as $max => $nom)
        if ($code !== null && $code <= $max) return $nom;
    return '';
}

/** Le relevé en une à trois phrases ; en court, dans une liste, une seule. @return list<string> */
function meteo_en_mots(\WP_Post $p, bool $court = false): array
{
    $r = lire_releve($p);
    // « + 0 » : pas de « -0 ».
    $n = fn(float $x, int $d = 0): string => number_format(round($x, $d) + 0, $d, ',', '');
    [$a, $m] = [$r['meteo'] ?? [], $r['mer'] ?? []];
    $o = [];
    if ($a) {
        $v = round($a['vent']);
        $o[] = $v < 1 ? 'Pas de vent' : 'Vent ' . ($a['de'] === null ? 'de ' : de(rose($a['de'])) . ', ') . $n($v) . ($v < 2 ? ' nœud' : ' nœuds')
            . ($court ? '' : ', force ' . force_vent($v) . ($a['rafales'] !== null && $a['rafales'] >= $v + 5 ? ', rafales à ' . $n($a['rafales']) : ''));
    }
    if ($m) $o[] = 'Vagues de ' . $n($m['vagues'], 1) . ' m' . ($court || $m['periode'] === null ? '' : ' toutes les ' . $n($m['periode']) . ' s')
        . (!$court && $m['houle'] !== null && $m['houle'] >= .5 ? ', houle ' . ($m['de'] === null ? '' : de(rose($m['de'])) . ' ') . 'de ' . $n($m['houle'], 1) . ' m' : '');
    if ($a) $o[] = $court ? $n($a['air']) . ' °C' : implode(', ', array_filter([ucfirst(ciel($a['ciel'])), $n($a['air']) . " °C dans l'air"])) . (($m['eau'] ?? null) === null ? '' : ' et ' . $n($m['eau']) . " °C dans l'eau");
    if ($court && $o) return [implode(', ', array_map(fn(string $x, int $i): string => $i ? lcfirst($x) : $x, $o, array_keys($o))) . '.'];
    return array_map(fn(string $x): string => "$x.", $o);
}

/** Le bas du récit devient la mer du moment : une crête aussi haute que les vagues, une aiguille dans le sens du vent. */
function mer_html(\WP_Post $p, bool $court): string
{
    $mots = meteo_en_mots($p, $court);
    if (!$mots) return '';
    $r = lire_releve($p);
    $h = min(17, 2 + 5 * (float)($r['mer']['vagues'] ?? 0));
    $crete = function (float $h, int $pas, int $depart): string {
        $d = "M$depart 18";
        for ($x = $depart; $x < 1200; $x += $pas) $d .= sprintf('q%d %.1F %d 0t%d 0', $pas / 4, -$h, $pas / 2, $pas / 2);
        return $d . 'V41H0Z';
    };
    $de = ($r['meteo']['vent'] ?? 0) >= 1 ? $r['meteo']['de'] ?? null : null;
    return '<div class="carnet-mer' . ($court ? ' est-court' : '') . '"><svg class="carnet-crete" viewBox="0 0 1200 40" preserveAspectRatio="none" aria-hidden="true"><path d="' . $crete($h, 240, -90) . '"/><path d="' . $crete($h * .8, 300, 0) . '"/></svg>'
        . ($de === null ? '' : '<svg class="carnet-vent" viewBox="0 0 48 48" aria-hidden="true"><circle cx="24" cy="24" r="22.5"/><path d="M24 1.5v5M24 41.5v5M1.5 24h5M41.5 24h5"/><path class="est-aiguille" transform="rotate(' . (int)round($de + 180) . ' 24 24)" d="M24 9l6.5 27L24 31.5 17.5 36z"/></svg>')
        . '<p>' . esc_html((string)preg_replace(['/(\d) (?=°C|m\b|s\b|nœud)/u', '/force (?=\d)/'], ["$1\u{a0}", "force\u{a0}"], implode(' ', $mots))) . '</p></div>';
}

/** La fiche d'un port sert à tous les récits qui y passent ; un mouillage sans port garde la sienne. */
function escale(\WP_Post $p): ?array
{
    $l = lire_releve($p)['lieu'] ?? [];
    $port = $l['port'] ?? [];
    if (!$port && !has_category('escales', $p)) return null;
    $cle = 'carnet_escale_' . (($port['cle'] ?? '') ?: 'recit' . $p->ID);
    $main = (array)get_option($cle, []);
    return ['cle' => $cle, 'nom' => ($main['nom'] ?? '') ?: ($port['nom'] ?? '') ?: (string)get_post_meta($p->ID, '_carnet_lieu', true) ?: ($l['ville'] ?? ''), 'ou' => implode(', ', array_unique(array_filter([$l['ville'] ?? '', $l['pays'] ?? '']))), 'port' => $port, 'notes' => (string)($main['notes'] ?? '')];
}

/** À la fin d'un récit : la météo pour tous ; l'escale selon la règle du trajet ; ses contacts et ses notes, à l'équipage seul. */
add_filter('render_block_core/post-content', function (string $h, array $b, \WP_Block $i): string {
    $p = get_post($i->context['postId'] ?? get_the_ID());
    if (!$p || $p->post_type !== 'post' || post_password_required($p)) return $h;
    $seul = is_singular();
    $mer = mer_html($p, !$seul);
    $fiche = $seul && trajet_visible() && ($e = escale($p)) ? fiche_escale($p, $e) : '';
    if ($mer . $fiche === '') return $h;
    wp_enqueue_style('carnet-releve', plugins_url('assets/releve.css', FICHIER), [], VERSION);
    sources($mer !== '', $fiche !== '' && !empty(lire_releve($p)['lieu']));
    return $h . $fiche . $mer;
}, 10, 3);

function fiche_escale(\WP_Post $p, array $e): string
{
    $equipage = est_equipage();
    if ($e['nom'] === '' && !$equipage) return '';
    $h = '<aside class="carnet-escale" aria-label="Escale"><h2>' . esc_html($e['nom'] ?: 'Escale') . '</h2>' . ($e['ou'] !== '' ? '<p class="carnet-escale-ou">' . esc_html($e['ou']) . '</p>' : '');
    if ($equipage) {
        $t = $e['port'];
        $l = array_filter([
            empty($t['vhf']) ? '' : 'VHF ' . esc_html($t['vhf']), empty($t['places']) ? '' : esc_html($t['places']) . ' places',
            empty($t['tel']) ? '' : '<a href="' . esc_url('tel:' . preg_replace('/[^\d+]/', '', $t['tel']), ['tel']) . '">' . esc_html($t['tel']) . '</a>',
            empty($t['site']) ? '' : '<a href="' . esc_url($t['site']) . '" rel="noopener noreferrer">' . esc_html((string)wp_parse_url($t['site'], PHP_URL_HOST)) . '</a>',
        ]);
        if ($l) $h .= '<p>' . implode(' · ', $l) . '</p>';
        if ($e['notes'] !== '') $h .= '<div class="carnet-escale-notes">' . wpautop(esc_html($e['notes'])) . '</div>';
        if (current_user_can('edit_post', $p->ID)) $h .= '<details><summary>' . ($e['notes'] === '' ? 'Ajouter nos bonnes adresses' : 'Modifier') . '</summary><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">'
            . '<input type="hidden" name="action" value="carnet_escale"><input type="hidden" name="recit" value="' . $p->ID . '">' . wp_nonce_field('carnet_escale_' . $p->ID, '_wpnonce', false, false)
            . '<label>Nom de l\'escale<input name="nom" maxlength="120" value="' . esc_attr($e['nom']) . '"></label>'
            . '<label>Bon à savoir<textarea name="notes" rows="4" maxlength="4000" placeholder="Prix, eau, douches, courses, bonnes tables…">' . esc_textarea($e['notes']) . '</textarea></label><small>Le public ne voit jamais ces notes.</small><button type="submit">Enregistrer</button></form></details>';
    }
    return $h . '</aside>';
}

add_action('admin_post_carnet_escale', function (): void {
    $p = get_post((int)($_POST['recit'] ?? 0));
    if (!$p || $p->post_type !== 'post' || !current_user_can('publish_posts') || !current_user_can('edit_post', $p->ID)) wp_die("Réservé à l'équipage.", '', 403);
    check_admin_referer('carnet_escale_' . $p->ID);
    if ($e = escale($p)) {
        $auto = ($e['port']['nom'] ?? '');
        $nom = mb_substr(sanitize_text_field(wp_unslash((string)($_POST['nom'] ?? ''))), 0, 120);
        update_option($e['cle'], ['nom' => $nom === $auto ? '' : $nom, 'notes' => mb_substr(sanitize_textarea_field(wp_unslash((string)($_POST['notes'] ?? ''))), 0, 4000)], false);
    }
    wp_safe_redirect(get_permalink($p) ?: home_url('/'));
    exit;
});

/** Les deux licences demandent de citer la source ; une fois par page suffit. */
function sources(bool $meteo, bool $escale): void
{
    static $vu = null;
    if ($vu === null) {
        $vu = [false, false];
        add_action('wp_footer', function () use (&$vu): void {
            $l = array_filter([
                $vu[0] ? 'Météo et mer calculées par des modèles, arrondies : <a href="https://open-meteo.com/" rel="noopener">Open-Meteo.com</a>, <a href="https://creativecommons.org/licenses/by/4.0/deed.fr" rel="noopener">CC BY 4.0</a>. Elles racontent, elles ne servent pas à naviguer.' : '',
                $vu[1] ? 'Escales : © les contributeurs d\'<a href="https://www.openstreetmap.org/copyright" rel="noopener">OpenStreetMap</a>.' : '',
            ]);
            if ($l) echo '<p class="carnet-sources">' . implode(' ', $l) . '</p>';
        });
    }
    $vu = [$vu[0] || $meteo, $vu[1] || $escale];
}
