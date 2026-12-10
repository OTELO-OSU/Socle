# Tableaux de bord

Module de pilotage intégré à Socle, qui reprend les tableaux de bord Power BI construits à partir des exports PLAIRe.
Il est accessible à tout utilisateur connecté via le bouton **Tableaux de bord** de la barre de menu.

## Principe

- Le backend (`GET /api/tableau-de-bord/donnees`) renvoie un jeu de données « à plat » (plateformes, équipements, personnels, réponses d'enquête). Ce jeu est **limité aux plateformes que l'utilisateur a le droit de lire** (voter `LIRE` : admin, direction d'OSU, DU et délégués de l'unité, responsables de la plateforme, utilisateurs qui partagent un tag avec elle).
- Le frontend fait tous les filtres et croisements en mémoire, comme Power BI : un clic sur une part ou une barre ajoute le filtre correspondant, qui s'applique aussi aux autres pages. Les filtres actifs sont rappelés sous forme de pastilles, avec un bouton **Effacer les sélections**.
- Par défaut, on affiche la dernière année saisie de chaque plateforme. Le sélecteur **Année de saisie** permet de choisir une campagne précise.
- Chaque graphique a un bouton qui affiche ses données sous forme de tableau, et un bouton qui l'exporte en image PNG (voir plus bas).
- Les plateformes des **instances Socle moissonnées** (Admin › Harvester) sont ajoutées à celles de l'instance (voir plus bas).

## Pages

| Page | Contenu | Source |
|---|---|---|
| Informations générales | Indicateurs (plateformes, équipements, coût total, personnes, ETP) ; plateformes par UMR ; taux d'utilisation (équipe opérante / collaboration interne / externe / prestation) ; tableau des plateformes | Socle |
| Équipements | Tranches de coût, curseurs coût et année d'achat, filtres marque / CPER / financeurs / origine / criticité / accès ; coût par année d'achat (légende au choix : UMR, financeurs, accès, marque) ; coût par UMR ; mode d'accès ; taux de remplissage ; détail des équipements | Socle + fichier « équipements » |
| Ressources humaines | Filtres statut / corps / genre / BAP / employeur, curseurs ETP et âge ; personnes ou ETP par corps (légende au choix : UMR, statut, genre, employeur, corps, BAP, plateforme) ; pyramide des âges ; répartition par genre ; tableau sans nom | Socle + fichier « personnels » |
| Utilisation des plateformes | Réponses, profils, affiliation (labo / équipe), utilisateurs par plateforme, catégorie d'utilisateurs, commentaires | fichier « enquêtes » |
| Utilisation par observatoire | Réponses rattachées à un observatoire : utilisateurs par plateforme et par observatoire, catégories, commentaires | fichier « enquêtes » (colonne `observatoire`) |
| Utilisation vs RH | Catégories d'utilisateurs par plateforme ; personnel par plateforme ; nuage de points utilisateurs × ETP ; tableaux de synthèse | Socle + fichier « enquêtes » |

Filtres communs à toutes les pages : instance Socle (si des instances sont moissonnées), UMR / UAR, plateforme, réseau, instrument national, type de labellisation, labellisation, type d'observatoire, observatoire, tag.

## Plateformes moissonnées

Quand l'instance moissonne d'autres instances Socle (entités `Harvester`, ajoutées avec un jeton HMT dans Admin › Harvester), les tableaux de bord incluent leurs plateformes.

- **Côté instance moissonnée** : `GET /api/hmt/tableau-de-bord?annee=…`, authentifié par les identifiants machine (en-tête `Basic`), comme les autres points d'accès `/hmt`. Le périmètre est celui du compte machine : les plateformes qui portent un de ses tags. La réponse ne contient **ni genre, ni âge, ni nom**, ni les réponses d'enquête non rattachées à une plateforme. Les données complémentaires importées sur cette instance (réseaux, labellisations, compléments d'équipement, enquêtes) sont incluses.
- **Côté instance qui moissonne** : chaque instance est interrogée une fois par heure et par année au plus (cache par instance, clé liée au jeton). Chaque champ reçu est vérifié et typé ; une réponse inattendue rend l'instance « indisponible » sans bloquer les autres. Les **droits de l'utilisateur sont vérifiés à chaque requête**, comme dans la liste des plateformes : administrateurs et direction d'OSU voient toutes les plateformes moissonnées, les autres seulement celles qui partagent un de leurs tags.
- Les identifiants distants sont préfixés par l'instance (`hôte#id`) : une plateforme, une personne ou une réponse d'enquête distante ne se confond jamais avec une locale. Deux plateformes de même nom dans deux instances sont affichées « Nom (hôte) ».
- Un bandeau signale les instances **indisponibles** (injoignables, erreur HTTP, données invalides : nouvel essai au chargement suivant) et **anciennes** (HTTP 404 : version de Socle sans ce point d'accès, réessayée après 10 minutes). Leurs plateformes ne sont alors pas comptées.
- L'interrupteur **Plateformes moissonnées** (en-tête) permet de travailler sur les seules plateformes de l'instance ; l'API correspondante est `GET /api/tableau-de-bord/donnees?moissonnees=0`.
- Genre et âge restent limités aux plateformes de l'instance : un message le rappelle sur la page Ressources humaines.

Pour qu'une instance moissonnée apparaisse, **elle doit être à jour** (version qui contient ce point d'accès) et son compte machine doit avoir les tags des plateformes à partager.

## Export en image PNG

Le bouton image en haut à droite de chaque graphique télécharge un PNG (double résolution, fond blanc) qui contient le titre, le graphique, sa légende et un pied d'image : page, année, sélections actives et date d'export. Nom du fichier : `socle_<page>_<titre>_<date>.png`.

- Les boutons (légende au choix, bascule tableau, export) ne figurent pas sur l'image.
- Les panneaux qui ne contiennent qu'un tableau n'ont pas de bouton d'export ; en mode « tableau », le bouton est masqué.

## Données complémentaires (Admin › Tableaux de bord)

Certaines données du Power BI ne sont pas saisies dans Socle. Un administrateur les importe sous forme de fichiers CSV (séparateur `;` ou `,`, UTF-8 ou Windows-1252) ou XLSX, dont la première ligne contient les en-têtes. Un modèle est téléchargeable pour chaque type.

- **Chaque import remplace toutes les données du même type.** Le bouton **Vérifier** produit le rapport (lignes valides, lignes ignorées et pourquoi) sans rien enregistrer.
- Les plateformes sont reconnues par leur nom officiel, leur forme développée, leur pseudo-ID ou leur ID Socle. Les libellés du type `PTF_CRPG-COMAX` sont acceptés.

| Type | Colonnes | Remarques |
|---|---|---|
| `plateformes` | `plateforme`, `reseau`, `observatoire_type`, `observatoire`, `labellisation_type`, `labellisation` | Plusieurs lignes possibles par plateforme (ex. deux labellisations) |
| `equipements` | `equipement_id` **ou** `plateforme` + `nom_equipement` ; `mode_acces`, `critique` (oui/non), `origine`, `cper` (oui/non) | `equipement_id` = colonne `#ID_Equipement` de l'export Excel Socle |
| `personnels` | `email`, `genre` (F/H), `annee_naissance` | Données personnelles : voir ci-dessous |
| `enquetes` | `enquete`, `id_reponse`, `laboratoire`, `equipe`, `profil`, `statut`, `observatoire`, `plateforme`, `type_utilisateur`, `commentaire` | Une ligne par réponse **et** par plateforme utilisée ; répondants anonymes |

Les principaux intitulés de l'export Power BI sont reconnus comme synonymes (ex. « ID de la réponse », « Quel est votre Observatoire ? », « Équipement critique(oui/non) »).

## Données personnelles

- Le genre et l'âge ne sont renvoyés **qu'aux administrateurs et à la direction de l'OSU**, et uniquement affichés de façon agrégée. Pour les autres profils, les visuels concernés affichent un message explicatif.
- Aucun nom d'agent n'est renvoyé par l'API des tableaux de bord : les personnes sont comptées via un identifiant technique.
- Les réponses d'enquête non rattachées à une plateforme Socle ne sont visibles que par les administrateurs et la direction de l'OSU.
- Le fichier « personnels » contient des données à caractère personnel : vérifiez la base légale et l'information des agents avant de l'importer (registre RGPD de l'établissement).

## Calculs

- **Coût** : la valeur saisie dans Socle (en k€) × 1 000. La quantité n'est pas multipliée : le coût saisi est considéré comme celui de la ligne. Pour changer cette règle, modifiez `TableauDeBordService::COUT_MULTIPLICATEUR` et `normaliserEquipement`.
- **Équipements** : somme des quantités des équipements actuels (les équipements « futurs » sont exclus).
- **Personnes** : nombre de personnes distinctes. Une personne affectée à deux plateformes compte une fois au total, mais apparaît dans chacune de ses plateformes.
- **ETP** : quotité (%) / 100, sommée sur les affectations.
- **Taux d'utilisation** : somme des pourcentages déclarés par chaque plateforme, puis répartition entre les 4 usages.
- **Taux de remplissage des équipements** : part des champs nom, marque, année, coût et financeur renseignés.
- Au-delà de 8 catégories dans une légende, les plus petites sont regroupées dans « Autres ». Les couleurs suivent l'entité (une UMR garde la même couleur sur toutes les pages).

## Essayer en local avec Docker

Les images publiées sur ghcr.io ne contiennent pas encore ce module (et, jusqu'à la version 1.0.0, elles ne sont construites qu'en amd64) : construisez-les depuis votre copie du dépôt. Indiquez à Docker Compose quelle surcharge utiliser en ajoutant **une** de ces lignes dans `.env` :

```sh
# Mac Apple Silicon (M1 à M4) : tout en arm64 natif
COMPOSE_FILE=docker-compose.yml:docker-compose.macos.yml
# PC ou serveur Intel / AMD
COMPOSE_FILE=docker-compose.yml:docker-compose.build.yml
```

Toutes les commandes `make` (qui appellent `docker compose`) utilisent alors les images construites localement (`socle-local/nginx` et `socle-local/php`) : aucune image amd64 n'est téléchargée depuis ghcr.io.

```sh
cp .env.example .env          # puis renseigner les variables (voir l'exemple ci-dessous)
make build-local              # construit les images nginx et php à partir du code local
make up
make jwt-generate              # facultatif : le conteneur php crée les clés JWT s'il n'en trouve pas
make migrate
make populate                 # choisir l'OSU
make create-admin
make demo-tableaux            # facultatif : données FICTIVES, base sans plateforme uniquement
```

Sur Mac, Docker Desktop (ou OrbStack / Colima) doit être lancé. La première construction prend quelques minutes (compilation des extensions PHP `gd`, `zip`, `pdo_pgsql`). Le fichier `.dockerignore` évite d'envoyer dans l'image les `node_modules` et `vendor` éventuellement installés sur le Mac, qui contiennent des binaires macOS inutilisables sous Linux.

Exemple de `.env` pour un poste local :

```sh
NGINX_PORT=127.0.0.1:8080
POSTGRES_PORT=127.0.0.1:55432
POSTGRES_PASSWORD=un-mot-de-passe-local
FRONT_HOST=http://localhost:8080
API_URL=http://localhost:8080/api
CORS_ALLOW_ORIGIN='^http://localhost:8080$'
APP_SECRET=une-chaine-aleatoire
JWT_PASSPHRASE=une-autre-chaine-aleatoire
MAILER_DSN=null://null
NOREPLY_EMAIL=noreply@localhost
COMPOSE_FILE=docker-compose.yml:docker-compose.macos.yml
```

Préfixer les ports par `127.0.0.1:` évite d'exposer nginx et PostgreSQL sur le réseau. En HTTP, utilisez `localhost` : le cookie de session est marqué `Secure`, et les navigateurs ne l'acceptent sur HTTP que pour `localhost`.

Ouvrez ensuite http://localhost:8080 et cliquez sur **Tableaux de bord**. La commande de démonstration écrit aussi les fichiers CSV équivalents dans `backend/var/tableau-de-bord-demo/` (dans le conteneur `php`), pour tester l'écran d'import :

```sh
docker compose cp php:/var/www/backend/var/tableau-de-bord-demo ./demo-csv
```

## Essayer le moissonnage avec deux instances locales

Voir la procédure pas à pas de la PR (deux piles Docker, `TDB_MOISSONNAGE_HTTP=true`). En résumé :

- `app:tableau-de-bord:demo --variante=distante --tag=1` crée sur la seconde instance des plateformes fictives d'un autre OSU (unités de l'OSUC : lancer `app:populate` avec « OSUC »), toutes avec le tag 1 ;
- `TDB_MOISSONNAGE_HTTP=true` sur l'instance qui moissonne lui fait interroger les instances en HTTP, sans chiffrement. **Essais locaux uniquement, jamais en production.**

## Fichiers

- Backend : `src/Controller/TableauDeBordController.php`, `src/Service/TableauDeBordService.php`, `src/Service/TableauDeBordMoissonnageService.php`, `src/Service/TableauDeBordImportService.php`, `src/Entity/TableauDeBord/*`, `src/Command/TableauDeBordDemoCommand.php`, migration `Version20261127215349`
- Frontend : `src/tableauDeBord/*` (pages, graphiques `@mui/x-charts`, modèle de filtres, `exportImage.ts`), `src/pages/TableauDeBordAdmin.tsx`
