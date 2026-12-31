<?php
declare(strict_types=1);
namespace Carnet;

/* Deux blocs écrits par le serveur, utilisés par le thème : le menu et la ligne sous le titre. */
add_action('init', function (): void {
    register_block_type('carnet/menu', ['api_version' => 3, 'title' => 'Menu du carnet', 'render_callback' => __NAMESPACE__ . '\\menu']);
    register_block_type('carnet/entete', ['api_version' => 3, 'title' => 'Auteurs et lieu', 'uses_context' => ['postId'], 'render_callback' => __NAMESPACE__ . '\\entete']);
});

function menu(): string
{
    $l = [];
    if (est_equipage()) {
        if (current_user_can('publish_posts')) $l['Écrire'] = home_url('/ecrire/');
        if (current_user_can('upload_files')) $l['Tous les textes'] = admin_url('edit.php');
        $l['Mon compte'] = admin_url('profile.php');
        $l['Se déconnecter'] = wp_logout_url(home_url('/'));
    } else $l["Espace équipage"] = wp_login_url(home_url('/ecrire/'));
    $h = $reste = '';
    foreach ($l as $nom => $url) ${in_array($nom, ['Écrire', 'Espace équipage'], true) ? 'h' : 'reste'} .= '<a href="' . esc_url($url) . '"' . ($nom === 'Écrire' ? ' class="est-action"' : '') . '>' . esc_html($nom) . '</a>';
    if ($reste !== '') $h .= "<details><summary>Équipage</summary><div>$reste</div></details>";
    return "<nav class=\"carnet-menu\" aria-label=\"Équipage\">$h</nav>";
}

function entete(array $a, string $c, \WP_Block $b): string
{
    $p = get_post($b->context['postId'] ?? get_the_ID());
    if (!$p || $p->post_type !== 'post' || post_password_required($p)) return '';
    $noms = array_map('esc_html', auteurs($p));
    $fin = count($noms) > 1 ? ' et ' . array_pop($noms) : '';
    $bord = heure_a_bord($p);
    // Dans une liste, la journée est déjà en tête : l'heure suffit.
    $quand = is_singular() ? esc_html((string)get_the_date('', $p)) : '<a class="carnet-heure" href="' . esc_url((string)get_permalink($p)) . '">' . esc_html($bord ?: (string)get_the_date('G \h i', $p)) . '</a>';
    $genre = get_the_category($p->ID)[0] ?? null;
    $bouts = [$quand, 'par ' . implode(', ', $noms) . $fin];
    if (is_singular() && $bord !== '') array_splice($bouts, 1, 0, [esc_html($bord)]);
    $lieu = (string)get_post_meta($p->ID, '_carnet_lieu', true);
    if ($lieu !== '') $bouts[] = esc_html($lieu);
    $pos = (string)get_post_meta($p->ID, '_carnet_position', true);
    if (est_equipage() && $pos !== '' && is_singular()) {
        [$lat, $lon] = explode(',', $pos);
        $bouts[] = '<a href="' . esc_url("https://www.openstreetmap.org/?mlat=$lat&mlon=$lon#map=10/$lat/$lon") . '" rel="noreferrer">' . esc_html(str_replace(',', ', ', $pos)) . '</a>';
    }
    $badge = $p->post_status === 'private' ? '<span class="carnet-badge">Équipage seulement</span> ' : '';
    if ($genre) $badge = '<span class="carnet-genre est-' . esc_attr($genre->slug) . '">' . esc_html($genre->name) . "</span> $badge";
    return "<p class=\"carnet-entete\">$badge" . implode(' · ', $bouts) . '</p>' . releve_html($p);
}
