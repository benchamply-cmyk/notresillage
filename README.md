# SILLAGE — Notre Sillage, carnet d'équipage — v0.6 — INT

Le carnet de bord de l'équipage, pour https://notresillage.com : un blog de voyage écrit à plusieurs, sur WordPress. Le site tourne sur un hébergement avec PHP et base de données (GitHub garde le code, il ne fait pas tourner WordPress). Rien n'est mis en ligne automatiquement depuis ce dépôt.

| Dossier | Contenu |
|---|---|
| `extension/carnet-equipage/` | comptes, connexion par code, page « Écrire », contenu interne, protection des fichiers, archives |
| `theme/carnet/` | l'apparence, modifiable dans Apparence › Éditeur |
| `outils/carte.py` | fabrique les fonds de carte à partir de Natural Earth |
| `essais/` | site jetable et essai de bout en bout |

## Installer chez OVH

Hébergement choisi : celui de `montroc.fr` (offre Startup), où le site montroc.fr reste en place. **Ne pas toucher à ses dossiers, à sa base ni au fichier `.ovhconfig`**, commun aux deux sites. Ils partagent l'espace disque, et une faille de l'un peut exposer l'autre : garder WordPress et ses extensions à jour. Ne pas restaurer une sauvegarde OVH de tout l'hébergement pour réparer le carnet : utiliser UpdraftPlus.

1. Hébergements web › `montroc.fr` : vérifier l'espace libre, qu'il reste une base de données à créer, que PHP est en 8.4 (le module WordPress d'OVH l'exige ; ce réglage vaut pour tous les sites de l'hébergement), et la date de renouvellement. Puis Mes sites › Ajouter un site : domaine existant `notresillage.com`, dossier racine `carnet` (nouveau), configuration DNS automatique, sans module. Recommencer pour `www.notresillage.com`, même dossier. Vérifier ensuite dans l'onglet SSL que les deux adresses ont un certificat actif.
2. Modules › Ajouter un module : mode **Simple**, WordPress, domaine `notresillage.com`. Ce mode crée une base neuve, sans risque de choisir celle de montroc.fr. Les identifiants arrivent par e-mail.
3. `PRIVE=dossier ./construire.sh` crée `dist/carnet.zip` et `dist/carnet-equipage.zip`. Le dossier privé contient la photo d'accueil et les icônes du vrai bateau, absentes de ce dépôt public ; sans lui, le thème garde un fond uni et un logo dessiné en 3D.
4. Dans WordPress : Apparence › Thèmes › Ajouter › Téléverser `carnet.zip`, activer. Puis Extensions › Ajouter › Téléverser `carnet-equipage.zip`, activer.
5. Réglages › Général : titre « Notre Sillage », langue française, fuseau horaire, les deux adresses en `https://` (OVH les met en `http://`). Supprimer le texte et la page d'exemple.
6. Menu **Équipage** : la ligne « Protection des fichiers internes vérifiée » doit paraître. Sinon, ne rien envoyer de confidentiel.
7. Inviter une première personne et vérifier que son e-mail arrive : la connexion par code en dépend. S'il tombe dans les indésirables, installer une extension SMTP reliée à une vraie boîte, de préférence à l'adresse du nouveau domaine.

## Sauvegarder

1. Installer l'extension gratuite **UpdraftPlus**, quitter son assistant.
2. Réglages : fichiers et base chaque jour, 14 copies gardées, envoi vers un Google Drive ou un autre espace **hors d'OVH**. L'accès à cet espace donne accès au contenu interne : le garder pour soi, avec la double authentification.
3. Lancer une première sauvegarde. Le menu **Équipage** montre la date de la dernière et prévient si elle a échoué, vieillit ou reste sans copie extérieure.
4. Restaurer : UpdraftPlus › Restaurer, cocher « Uploads » et « Database ».

En plus, **Équipage › Archive** télécharge un mois en ZIP : un dossier par texte, rangé par date, lisible sans WordPress. Elle ne sert pas à restaurer le site.

## Écrire

- **Comme une app** : ouvrir `/ecrire/` dans Safari ou Chrome et suivre l'encadré « Mettre le carnet sur l'écran d'accueil ». L'icône ouvre « Écrire » en plein écran. Sur iPhone, installer avant de se connecter : l'app ne partage pas la connexion de Safari, et le lien de l'e-mail s'ouvre dans Safari, donc y recopier le code. Une icône choisie dans Réglages › Général › Icône du site remplace celle du carnet.
- **Au téléphone** : `/ecrire/`. On choisit le moment (navigation, escale, péripétie…), on écrit quelques lignes, et « Ajouter ma position sur la carte » place le récit sur le trajet. Texte, photos, vidéos, voix enregistrée sur place, sons, PDF, GPX, liens YouTube ou Vimeo. 2 Go au plus par fichier. Sans réseau, l'envoi attend et reprend où il en était, page ouverte. Le texte commencé reste sur l'appareil ; les fichiers sont à rajouter si la page se ferme.
- **À l'ordinateur** : l'éditeur WordPress, avec le bloc « Équipage seulement ».
- **À plusieurs** : chaque équipier peut compléter les textes et brouillons des autres. WordPress garde les versions et signale si quelqu'un modifie déjà le texte. Les auteurs sont cités ensemble. Un équipier ne supprime que ses textes et n'a pas accès aux réglages.

## Public ou interne

| | Public | Équipage |
|---|---|---|
| Texte « Tout le monde » | oui | oui |
| Texte « L'équipage » (privé dans WordPress) | non | oui |
| Note ou fichier « Équipage seulement » dans un texte public | non | oui |
| Nom du lieu | suit le texte | oui |
| Trajet sur la carte | non, sauf si le responsable l'ouvre : textes publics, à un kilomètre près | oui |
| Météo et état de la mer | suit le texte | oui |
| Heure à bord, port de l'escale | comme le trajet | oui |
| Contacts et notes d'une fiche d'escale | jamais | oui |
| Coordonnées GPS exactes | jamais | oui |
| Photo d'origine en grande taille | jamais | oui |

- La page « Écrire » propose « L'équipage » d'abord. **L'éditeur WordPress et son app proposent « Public »** : vérifier la visibilité avant de publier. Un brouillon commencé pour l'équipage reste interne à sa première publication.
- Un fichier est public seulement si un texte public le montre. Repasser le texte en interne ferme aussi ses fichiers, mais une copie déjà vue peut rester une heure dans un navigateur.
- Lieu et appareil sont retirés des photos JPEG montrées au public, et effacés des PNG, WebP et vidéos à l'envoi. Une vidéo dont la trace GPS ne s'efface pas (caméra d'action) reste réservée à l'équipage. Un PDF ou un GPX est publié tel quel.
- Une extension de cache de pages doit ignorer les personnes connectées. Un hébergement sans Apache (Nginx seul) ne convient pas.
- Désactiver l'extension repasse en interne les textes publics qui ont une note d'équipage : les republier ensuite à la main.

## La carte

- L'accueil pose le récit sur une carte fournie avec l'extension (Natural Earth, domaine public) : aucun service extérieur, aucun suivi des visiteurs (la vue 3D fait exception). Elle avance avec la lecture. Les côtes sont justes à 350 m environ : elle raconte, elle ne sert pas à naviguer.
- Les étapes sont les textes qui ont une position, reliées en ligne droite. **Équipage › Trajet sur la carte** décide qui voit le trajet, et relie une page « voyage » de Bottle Earth : le carnet trace alors la route qu'elle publie (relue une fois par heure) et propose « Film du voyage ». Cette page-là est publique, avec trois jours de retard, quel que soit le réglage du carnet.
- **Vue 3D** : le trajet, les photos des étapes et le bateau en 3D sur le globe de Google. Le catamaran (`assets/catamaran.glb`) vient de la page « voyage » de Bottle Earth, modélisé d'après photos. Il faut une clé Google Maps à part, collée dans **Équipage › Trajet sur la carte**, limitée dans Google Cloud à « Maps JavaScript API » et à `https://notresillage.com/*`. Google compte chaque globe créé (« Immersive Maps » : 5 000 gratuits par mois, puis 7 $ les 1 000 ; tarif lu le 31/12/2026) : poser un quota quotidien dans Google Cloud. Rien n'est demandé à Google avant l'accord de la personne.

## Météo, heure à bord et escales

Un récit qui a une position reçoit, quelques instants après l'envoi, un relevé rangé avec lui. L'équipage n'a rien à remplir. Si un service ne répond pas, le récit paraît quand même et le carnet réessaie plus tard.

- **Météo et mer** : une phrase au bas du récit, sur une mer dont la crête suit la hauteur des vagues ; l'aiguille montre où va le vent. modèles d'[Open-Meteo](https://open-meteo.com/), à l'heure du récit, position arrondie à dix kilomètres. Gratuit et sans clé tant que le site reste [non commercial](https://open-meteo.com/en/terms), sans publicité ni abonnement. Rien avant 2022. Ces valeurs racontent, elles ne servent pas à naviguer.
- **Heure à bord** : calculée par le carnet. Près d'une terre, un fuseau du pays ; au large, le fuseau nautique, en heures entières. Une date saisie dans « Écrire » suit l'heure du téléphone.
- **Escale** : port de plaisance à moins de 2,5 km et commune, d'après [OpenStreetMap](https://www.openstreetmap.org/copyright), position arrondie à un kilomètre ; deux demandes par récit, selon les [règles de Nominatim](https://operations.osmfoundation.org/policies/nominatim/). La fiche paraît à la fin du récit. L'équipage y corrige le nom et ajoute ses notes ; elle resservira aux récits suivants dans le même port. Sans port proche, seuls les récits de la rubrique « Escales » ont une fiche.
- Le pied de page cite ces deux sources, comme leurs licences le demandent : ne pas le retirer.

## Limites connues

- L'écriture demande une page déjà ouverte : il n'y a pas de mode hors ligne complet.
- Une vidéo d'iPhone au format HEVC peut ne pas se lire sur certains appareils. Dans Réglages › Appareil photo › Formats, choisir « Le plus compatible ».
- Les sauvegardes et le ménage partent lors d'une visite du site. S'il n'en reçoit presque aucune, programmer chez OVH un appel quotidien à `wp-cron.php`.

## Essayer

Demande Docker, ffmpeg, Python avec Pillow, et Playwright.

```sh
essais/monter.sh
node essais/essai.mjs
```

## Licence

GPL 2.0 ou ultérieure, comme WordPress l'exige d'une extension ou d'un thème diffusés. Polices Newsreader et Barlow sous licence OFL. Leaflet sous licence BSD. Fonds de carte Natural Earth, domaine public.

## Historique

- **v0.8** : vue 3D corrigée avec le vrai Google : récits sans photo, bateau posé au niveau de la mer, message distinct d'un refus de clé ; extension 0.5.1.
- **v0.7** : le bateau en 3D sur le globe de Google ; message clair si Google refuse la clé ; extension 0.5.0.
- **v0.6** : météo, mer, heure à bord et fiches d'escales, ajoutées seules aux récits qui ont une position ; extension 0.4.0.
- **v0.5** : fonds marins corrigés au large (Atlantique, Pacifique) ; extension 0.3.1.
- **v0.4** : nouveau thème : photo d'accueil, puis récits par journée posés sur la carte du voyage ; page « Écrire » simplifiée ; route de Bottle Earth et globe 3D de Google.
- **v0.3** : le carnet s'installe sur l'écran d'accueil ; logo (l'arrière du bateau et son sillage) ; lien vers UpdraftPlus corrigé ; guide OVH complété.
- **v0.2** : dépôt à part, titre « Notre Sillage », adresse notresillage.com, hébergement partagé avec montroc.fr.
- **v0.1** : première version, non mise en ligne. Adresse décidée : un domaine à part.
