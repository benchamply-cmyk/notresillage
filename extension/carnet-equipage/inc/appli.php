<?php
declare(strict_types=1);
namespace Carnet;

/*
 * Le carnet s'installe sur l'écran d'accueil comme une app : son icône ouvre « Écrire » en plein écran.
 * Sur iPhone, l'app ne partage pas la connexion de Safari : on installe d'abord, on se connecte ensuite.
 */
const COULEUR = '#0b2536';

/** L'icône du site choisie dans WordPress, sinon celle du carnet. */
function icone(int $taille): string
{
    return (string)get_site_icon_url($taille, plugins_url("assets/icone-$taille.png", FICHIER));
}

add_action('init', function (): void {
    if (($_GET['carnet_appli'] ?? '') !== 'manifeste') return;
    $nom = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
    $icones = [];
    foreach ([192, 512] as $t) $icones[] = ['src' => icone($t), 'sizes' => "{$t}x$t", 'purpose' => 'any'];
    // Android découpe cette icône en rond : seule la nôtre a la marge nécessaire.
    if (!has_site_icon()) $icones[] = ['src' => icone(512), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'];
    header('Content-Type: application/manifest+json; charset=utf-8');
    header('Cache-Control: public, max-age=3600');
    echo wp_json_encode([
        'id' => home_url('/ecrire/'), 'name' => $nom, 'short_name' => $nom, 'lang' => 'fr', 'start_url' => home_url('/ecrire/'), 'scope' => home_url('/'),
        'display' => 'standalone', 'background_color' => '#ffffff', 'theme_color' => COULEUR, 'icons' => $icones,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
});

function entete_appli(): void
{
    echo '<link rel="manifest" href="' . esc_url(home_url('/?carnet_appli=manifeste')) . '">'
        . '<meta name="theme-color" content="' . COULEUR . '"><meta name="apple-mobile-web-app-title" content="' . esc_attr(get_bloginfo('name')) . '">';
    // WordPress écrit lui-même ces lignes quand le site a une icône.
    if (!has_site_icon()) echo '<link rel="icon" href="' . esc_url(icone(192)) . '" sizes="192x192"><link rel="apple-touch-icon" href="' . esc_url(icone(180)) . '">';
    echo "\n";
}
add_action('wp_head', __NAMESPACE__ . '\\entete_appli');
add_action('login_head', __NAMESPACE__ . '\\entete_appli');

/** Mode d'emploi montré sur téléphone, et masqué une fois dans l'app. */
function aide_installation(): string
{
    wp_enqueue_style('carnet-ecrire', plugins_url('assets/ecrire.css', FICHIER), [], VERSION);
    wp_enqueue_script('carnet-appli', plugins_url('assets/appli.js', FICHIER), [], VERSION, ['in_footer' => true]);
    return '<details class="carnet-installer"' . (est_equipage() ? '' : ' open') . '><summary>Mettre le carnet sur l\'écran d\'accueil</summary>'
        . '<p data-installer hidden><button type="button" class="wp-element-button">Installer</button></p>'
        . '<p data-iphone><b>iPhone, dans Safari.</b> Touchez le bouton Partager (un carré avec une flèche vers le haut ; il est parfois rangé derrière « … »), puis « Sur l\'écran d\'accueil », puis « Ajouter ».</p>'
        . '<p data-android><b>Android, dans Chrome.</b> Touchez ⋮ en haut à droite, puis « Ajouter à l\'écran d\'accueil » ou « Installer l\'application ».</p>'
        . '<p>Ouvrez ensuite le carnet avec sa nouvelle icône, et connectez-vous là : une seule fois suffit pour six mois.</p></details>';
}
