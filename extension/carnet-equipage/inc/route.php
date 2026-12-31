<?php
declare(strict_types=1);
namespace Carnet;

/*
 * La carte du voyage : les textes qui ont une position, reliés dans l'ordre du récit. Le public ne voit le trajet que si
 * le responsable l'ouvre ; il ne reçoit alors que les textes publics, à un kilomètre près.
 */
add_action('init', function (): void {
    register_block_type('carnet/route', ['api_version' => 3, 'title' => 'Carte du voyage', 'render_callback' => __NAMESPACE__ . '\\route']);
    register_block_type('carnet/jour', ['api_version' => 3, 'title' => 'Date, quand le jour change', 'uses_context' => ['postId'], 'render_callback' => __NAMESPACE__ . '\\jour']);
    register_block_type('carnet/accueil', ['api_version' => 3, 'title' => "Photo d'accueil", 'render_callback' => __NAMESPACE__ . '\\accueil']);
});

function etapes(): array
{
    $equipage = est_equipage();
    if (!$equipage && !get_option('carnet_trajet_public')) return [];
    $o = [];
    foreach (get_posts([
        'numberposts' => -1, 'post_status' => $equipage ? ['publish', 'private'] : 'publish', 'has_password' => false,
        'orderby' => ['date' => 'ASC', 'ID' => 'ASC'], 'meta_key' => '_carnet_position',
    ]) as $p) {
        $pos = array_map('floatval', explode(',', (string)get_post_meta($p->ID, '_carnet_position', true)));
        if (count($pos) !== 2) continue;
        if (!$equipage) $pos = array_map(fn(float $x): float => round($x, 2), $pos);
        $o[] = ['id' => $p->ID, 'pos' => $pos, 'nom' => (string)get_post_meta($p->ID, '_carnet_lieu', true) ?: titre($p), 'jour' => get_the_date('j M', $p), 'le' => (int)get_post_time('U', true, $p),
            'photo' => (string)get_the_post_thumbnail_url($p, 'thumbnail'), 'lien' => get_permalink($p)];
    }
    return $o;
}

/**
 * La route notée par une page « voyage » de Bottle Earth : elle y est publique, avec trois jours de retard. On la relit une
 * fois par heure ; si elle ne répond pas, la carte relie les étapes en ligne droite.
 * @return list<array{0: float, 1: float, 2: int}>
 */
function trace(): array
{
    $page = (string)get_option('carnet_voyage_3d');
    if ($page === '' || (!est_equipage() && !get_option('carnet_trajet_public'))) return [];
    $cle = 'carnet_trace_' . md5($page);
    $t = get_transient($cle);
    if (!is_array($t)) {
        $r = wp_safe_remote_get('https://' . wp_parse_url($page, PHP_URL_HOST) . '/api/voyage', ['timeout' => 4, 'limit_response_size' => 4 * MB_IN_BYTES]);
        $t = is_wp_error($r) ? [] : lire_trace((string)wp_remote_retrieve_body($r));
        set_transient($cle, $t, HOUR_IN_SECONDS);
    }
    return est_equipage() ? $t : array_map(fn(array $p): array => [round($p[0], 2), round($p[1], 2), $p[2]], $t);
}

function lire_trace(string $json): array
{
    $o = [];
    foreach ((array)(json_decode($json, true)['voyage']['lines'] ?? []) as $l) foreach ((array)($l['points'] ?? []) as $i => $p)
        if (is_numeric($p[0] ?? null) && is_numeric($p[1] ?? null) && abs($p[0]) <= 90 && abs($p[1]) <= 180) $o[] = [(float)$p[0], (float)$p[1], (int)($l['times'][$i] ?? 0)];
    usort($o, fn(array $a, array $b): int => $a[2] <=> $b[2]);
    // Une carte de cette taille ne montre pas plus de détail.
    $pas = max(1, (int)ceil(count($o) / 4000));
    return array_values(array_filter($o, fn(int $i): bool => $i % $pas === 0 || $i === count($o) - 1, ARRAY_FILTER_USE_KEY));
}

function titre(\WP_Post $p): string { return wp_specialchars_decode(wp_strip_all_tags(get_the_title($p)), ENT_QUOTES); }

function route(): string
{
    $etapes = etapes();
    $actif = is_singular('post') ? get_queried_object_id() : 0;
    if ($actif && !in_array($actif, array_column($etapes, 'id'), true)) return '';
    $base = plugins_url('assets/', FICHIER);
    wp_enqueue_style('leaflet', $base . 'carte/leaflet.css', [], '1.9.4');
    wp_enqueue_style('carnet-route', $base . 'route.css', ['leaflet'], VERSION);
    wp_enqueue_script('leaflet', $base . 'carte/leaflet.js', [], '1.9.4', ['in_footer' => true]);
    wp_enqueue_script('carnet-route', $base . 'route.js', ['leaflet'], VERSION, ['in_footer' => true]);
    $droit = est_equipage() || get_option('carnet_trajet_public');
    $google = $droit && $etapes ? (string)get_option('carnet_cle_google') : '';
    if ($google !== '') wp_enqueue_script('carnet-globe', $base . 'globe.js', ['carnet-route'], VERSION, ['in_footer' => true]);
    // Google n'affiche pas un modèle dont l'adresse finit par « ?ver= » : si le fichier change, changer son nom.
    $bateau = file_exists(get_theme_file_path('images/marque.webp')) ? get_theme_file_uri('images/marque.webp') : '';
    wp_add_inline_script('carnet-route', 'window.CARNET_ROUTE=' . wp_json_encode(['fonds' => $base . 'carte/', 'v' => VERSION, 'etapes' => $etapes, 'trace' => trace(), 'actif' => $actif, 'google' => $google, 'bateau' => $google !== '' ? $bateau : '', 'modele' => $google !== '' ? $base . 'catamaran.glb' : ''], JSON_HEX_TAG | JSON_HEX_AMP) . ';', 'before');
    $trois = (string)get_option('carnet_voyage_3d');
    $trois = $trois !== '' && $droit ? '<a href="' . esc_url($trois) . '" target="_blank" rel="noopener">Film du voyage</a>' : '';
    if ($google !== '') $trois = '<button type="button" data-globe hidden>Vue 3D</button>' . $trois;
    return "<section class=\"carnet-route\" aria-label=\"Carte du voyage\"><div data-carte></div><div class=\"carnet-bilan\"><p data-milles hidden></p>$trois</div></section>";
}

/** Une date en tête de chaque journée, dans une liste de textes. */
function jour(array $a, string $c, \WP_Block $b): string
{
    static $dernier = '';
    $p = get_post($b->context['postId'] ?? get_the_ID());
    if (!$p || ($j = (string)get_the_date('Y-m-d', $p)) === $dernier) return '';
    $dernier = $j;
    return '<h2 class="carnet-jour"><time datetime="' . $j . '">' . esc_html((string)get_the_date('l j F', $p)) . '<small>' . esc_html((string)get_the_date('Y', $p)) . '</small></time></h2>';
}

function accueil(): string
{
    if (is_paged()) return '';
    $image = file_exists(get_theme_file_path('images/accueil.webp')) ? '<img src="' . esc_url(get_theme_file_uri('images/accueil.webp')) . '" alt="" fetchpriority="high">' : '';
    $d = get_posts(['numberposts' => 1, 'post_status' => est_equipage() ? ['publish', 'private'] : 'publish', 'has_password' => false, 'meta_key' => '_carnet_lieu'])[0] ?? null;
    $lieu = $d ? '<p class="carnet-nouvelles">Dernière escale racontée<b>' . esc_html((string)get_post_meta($d->ID, '_carnet_lieu', true)) . '</b>' . esc_html((string)get_the_date('j F Y', $d)) . '</p>' : '';
    $devise = get_bloginfo('description');
    return '<section class="carnet-accueil">' . $image . '<div><h1>' . esc_html(get_bloginfo('name')) . '</h1><p>' . esc_html($devise ?: "Le carnet de bord de l'équipage") . "</p>$lieu"
        . '<a class="carnet-ouvrir" href="#carnet">Ouvrir le carnet</a></div></section>';
}

/* Dans une liste, un texte sans titre choisi n'affiche pas « Le 3 janvier 2027 » sous la même date. */
add_filter('render_block_core/post-title', fn(string $h): string => !is_singular() && preg_match('@>\s*Le \d{1,2}(er)? \S+ \d{4}\s*<@u', $h) ? '' : $h);
/* Sans cela, un iPhone montre une vidéo noire tant qu'on ne la lance pas. */
add_filter('render_block_core/video', fn(string $h): string => (string)preg_replace('@<video (.*?)src="([^"#]+)"@', '<video $1playsinline preload="metadata" src="$2#t=0.1"', $h, 1));

add_action('admin_post_carnet_trajet', function (): void {
    if (!current_user_can('manage_options')) wp_die('Réservé au responsable du site.', '', 403);
    check_admin_referer('carnet_trajet');
    update_option('carnet_trajet_public', ($_POST['trajet'] ?? '') === 'public' ? 1 : 0);
    $u = esc_url_raw(trim(wp_unslash((string)($_POST['voyage'] ?? ''))), ['https']);
    update_option('carnet_voyage_3d', $u);
    $g = trim(wp_unslash((string)($_POST['cle_google'] ?? '')));
    if ($g === '' || preg_match('/^[\w-]{20,80}$/', $g)) update_option('carnet_cle_google', $g);
    delete_transient('carnet_trace_' . md5($u));
    wp_safe_redirect(admin_url('admin.php?page=carnet&resultat=trajet'));
    exit;
});
