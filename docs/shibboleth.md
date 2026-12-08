# Connexion fédérée avec Shibboleth

## URL à protéger

Configurez Shibboleth sur l'URL publique **`https://<hôte>/loginCAS`** pour
qu'une authentification soit obligatoire avant que la requête n'atteigne Socle.
Le bouton « Se connecter avec votre établissement » ouvre cette URL.

La configuration Nginx fournie transmet ensuite cette requête à Symfony sous
l'URL interne `/api/connexionFede`. L'accès direct à `/api/connexionFede` est
refusé par le Nginx fourni ; ce n'est pas l'URL à utiliser comme point d'entrée
public pour Shibboleth.

Le dépôt ne configure pas lui-même Shibboleth : son installation, les URL de
service provider sous `/Shibboleth.sso/` et la protection de `/loginCAS` doivent
être mises en place dans l'infrastructure de déploiement. Le chemin frontend
`/callbackCas` est une page de retour de Socle, pas l'URL à protéger pour
authentifier l'utilisateur.

## Attributs transmis à Socle

Après authentification, le composant Shibboleth ou le proxy de confiance doit
transmettre les attributs suivants au backend sous forme d'en-têtes HTTP :

| En-tête HTTP | Attribut attendu | Utilisation par Socle |
| --- | --- | --- |
| `mail` | Adresse électronique | Recherche du compte ou création d'une demande d'inscription |
| `givenname` | Prénom | Prénom de l'utilisateur |
| `sn` | Nom de famille | Nom de l'utilisateur |

Les noms d'en-têtes HTTP ne sont pas sensibles à la casse. Le fournisseur
d'identité doit fournir ces attributs et la configuration Shibboleth doit les
faire correspondre aux en-têtes attendus. S'il manque un de ces trois en-têtes,
Socle redirige vers `/callbackCas?status=error`.

## Sécurité et activation

**N'activez pas la fédération tant que les points suivants ne sont pas
garantis :**

- Seules les requêtes authentifiées par Shibboleth peuvent atteindre
  `/loginCAS`.
- Le proxy supprime les en-têtes `mail`, `givenname` et `sn` fournis par le
  client, puis les remplace par les attributs de la session authentifiée.
- Aucun accès direct ou contournement ne permet d'atteindre Symfony ou PHP-FPM
  avec des en-têtes d'identité contrôlés par le client, y compris via une autre
  route ou un autre proxy.
- Les échanges externes utilisent HTTPS et les communications entre composants
  sont protégées et limitées aux services de confiance.

La configuration Nginx du dépôt ne protège pas `/loginCAS` avec Shibboleth à
elle seule. Si une de ces conditions manque, un utilisateur pourrait se faire
passer pour un autre. Vérifiez notamment qu'une requête anonyme ou portant des
en-têtes d'identité falsifiés ne permet pas de se connecter.

Une fois la protection vérifiée, définissez `FEDE_ACTIVE=true` dans le `.env`
de déploiement et redémarrez les conteneurs. Avec `FEDE_ACTIVE=false` (valeur
par défaut), le bouton est masqué et Symfony refuse la connexion fédérée.

## Retour et déconnexion

Après traitement, Symfony redirige vers `/callbackCas?status=success` en cas
de connexion réussie, vers `/callbackCas?status=nonAdmis` si le compte n'est
pas admis, ou vers `/inscription` si une inscription fédérée est nécessaire.
La déconnexion fédérée utilise `/Shibboleth.sso/Logout` avec un retour vers
`/deconnexion` ; ce point de terminaison doit être fourni par Shibboleth.
