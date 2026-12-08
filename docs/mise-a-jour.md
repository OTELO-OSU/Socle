# Comment mettre à jour une instance de SOCLE

![Image de la notification](./assets/maj.png)

## Exemple :

Dans l'image précédente on me précise que la nouvelle version v1.0.0 est disponible et que je actuellement sur la v0.0.0.

Dans mon .env je peux actuellement retrouver

```
APP_VERSION=0.0.0
```

Je vais simplement la modifier de manière à avoir la nouvelle version comme ci-dessous.

```
APP_VERSION=1.0.0
```

Je vais en suite supprimer les conteneures actuels avec la commande

```sh
make down
```

Puis les relancer avec

```sh
make up
```

J'execute ensuite les migrations pour prévenir tout problème avec le changement de schéma de la base de données

```sh
make migrate
```

Et vous êtes désormais sur la nouvelle version 🎉
## Réglages de sécurité à vérifier dans `.env`

Ces réglages ne sont pas modifiés par la mise à jour : vérifiez-les une fois sur chaque instance, puis relancez `make down && make up`.

| Variable | Valeur recommandée | Pourquoi |
|---|---|---|
| `NGINX_PORT` | `127.0.0.1:<port>` (ex. `127.0.0.1:49110`) | Sans `127.0.0.1:`, Docker publie nginx sur toutes les interfaces, en passant outre le pare-feu : on peut alors joindre l'application sans passer par Apache et Shibboleth. |
| `POSTGRES_PORT` | `127.0.0.1:<port>`, ou retirer la publication | Même raison : la base ne doit pas être joignable depuis le réseau. |
| `TRUSTED_PROXIES` | `PRIVATE_SUBNETS` | Les limites de débit (connexion, mot de passe oublié, contact) s'appliquent à l'IP du visiteur transmise par Apache (`X-Forwarded-For`), et non plus à celle de la passerelle Docker, commune à tout le monde. À n'utiliser que si `NGINX_PORT` est lié à `127.0.0.1`. |
| `CORS_ALLOW_ORIGIN` | vide | Le front et l'API ont la même origine : aucune origine tierce n'a besoin d'appeler l'API. Vide signifie désormais « aucune » (auparavant : « toutes »). |

## Partage entre instances (HMT)

Les points d'accès machine d'export (`/api/hmt/plateformes/export` et `/api/hmt/plateforme/export-data-all`) sont désormais limités, comme les autres, aux plateformes qui portent un tag du compte machine. Pour qu'une instance partenaire exporte des plateformes, ajoutez les tags correspondants à son HMT dans **Admin › Harvester**.
