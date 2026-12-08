# Recoupement du parc

AssetMatch confronte ce que GLPI dit de chaque matériel (utilisateur attribué, lieu, statut) à ce que l’agent d’inventaire voit réellement (personne connectée, dernier inventaire), et relie les cartes SIM, les lignes et les personnes. Chaque écart devient une anomalie, avec son motif et la solution proposée.

Le plugin ne modifie rien dans GLPI sans un clic d’un administrateur et une confirmation.

## Les pages

| Page | Ce qu’elle montre |
| --- | --- |
| Tableau de bord | Matériel contrôlé, taux de matériel complet, anomalies ouvertes par gravité, matériel à récupérer, matériel muet, garanties qui expirent sous 90 jours ; évolution sur 30 jours, 6 mois ou 12 mois ; répartition par règle, par lieu et par ancienneté. |
| Personnes | Pour chaque personne : ordinateurs, téléphones, cartes SIM, lignes et anomalies. La fiche d’une personne distingue le matériel **attribué** de celui où l’agent la voit **connectée**. |
| Matériel | Tous les ordinateurs et téléphones avec l’utilisateur attribué, l’utilisateur vu par l’agent, le lieu, le statut et le dernier inventaire. |
| Anomalies | Liste filtrable (état, règle, gravité, type) avec les actions. |
| Suivi | Journal des actions (qui, quand, avant et après), anomalies corrigées ou résolues, exceptions. |
| Configuration | Règles et seuils par entité, accès nominatifs, ce guide, licence. |

Un onglet **Recoupement** s’ajoute aussi sur les fiches des utilisateurs, ordinateurs, téléphones et lignes.

## L’analyse

L’action automatique « Analyse du parc (recoupement) » tourne chaque nuit, entre 1 h et 6 h. Elle peut aussi être lancée depuis le tableau de bord (« Lancer l’analyse maintenant »). Chaque analyse enregistre les compteurs du jour : les graphes se remplissent au fil des jours.

L’utilisateur vu par l’agent vient du champ « Contact » remonté par l’inventaire (`identifiant`, `DOMAINE\identifiant`, `identifiant@domaine` ou adresse e-mail), rapproché de l’identifiant ou de l’adresse e-mail d’un utilisateur GLPI.

## Les règles

| Règle | Contrôle | Gravité par défaut | Correction proposée |
| --- | --- | --- | --- |
| Utilisateur réel différent de l’attribué | Ordinateurs, téléphones | Moyenne | Attribuer à l’utilisateur détecté |
| Matériel en service sans utilisateur | Ordinateurs, téléphones | Moyenne | Attribuer à l’utilisateur détecté |
| Matériel d’une personne partie | Ordinateurs, téléphones, cartes SIM, lignes | Haute | Retirer l’attribution (statut « à récupérer ») |
| Lieu différent de celui de l’utilisateur | Ordinateurs, téléphones | Basse | Donner au matériel le lieu de son utilisateur |
| Carte SIM sans ligne | Cartes SIM | Moyenne | — |
| Ligne sans carte SIM | Lignes | Moyenne | — |
| Ligne et téléphone au nom de deux personnes | Lignes | Haute | Donner à la ligne l’utilisateur du téléphone |
| Carte SIM avec ligne mais dans aucun appareil | Cartes SIM | Basse | — |
| Matériel muet | Ordinateurs, téléphones inventoriés par l’agent | Moyenne | Poser le statut choisi pour le matériel muet |
| Plusieurs matériels du même type | Personnes | Basse | — |
| Même n° de série sur plusieurs fiches | Ordinateurs, téléphones | Haute | — |
| Nom hors règle de nommage | Ordinateurs, téléphones | Basse | Renommer avec le nom attendu |
| Comptes fermés, matériel encore attribué | Personnes (avec AccessLife) | Haute | — (checklist de récupération) |
| Appareil du MDM absent de GLPI | Appareils MDM | Moyenne | Créer la fiche téléphone |
| Téléphone de GLPI absent du MDM | Téléphones (entités couvertes par un MDM) | Moyenne | — |

« Utilisateur réel différent » reste **sous surveillance** pendant le seuil réglé (30 jours par défaut) avant de s’ouvrir : un prêt de quelques jours ne déclenche rien.

Une personne « partie » est un utilisateur GLPI désactivé ou supprimé.

## Les actions sur une anomalie

- **Corriger** : applique la correction dans GLPI, après confirmation. Les droits GLPI de la personne sont vérifiés et la modification apparaît dans l’historique de l’élément.
- **Écarter › Ignorer** : l’anomalie est mise de côté tant que la situation ne change pas. Si elle change (autre utilisateur détecté, autre lieu), une nouvelle anomalie s’ouvre.
- **Écarter › Exception** : la règle ne s’applique plus à cet élément, quelle que soit la situation (PC partagé, personne autorisée à avoir deux téléphones). Les exceptions se retirent dans Suivi › Exceptions.
- **Créer un ticket** : crée un ticket GLPI avec le motif et la solution, lié au matériel. Aucun ticket n’est créé automatiquement.

Les cases à cocher permettent de corriger, ignorer ou mettre en exception plusieurs anomalies à la fois. Un motif est obligatoire pour écarter.

Une anomalie qui n’est plus trouvée par l’analyse passe en « Résolue ».

## La configuration

Les réglages se font **par entité** (un client par entité). Une entité sans réglages propres suit son parent le plus proche, puis les valeurs par défaut. « Suivre de nouveau le parent » retire les réglages de l’entité.

- **Règles** : chaque règle s’active ou se désactive, et sa gravité se règle.
- **Seuils** : types de matériel contrôlés, délai avant l’alerte « utilisateur réel différent », délai avant « matériel muet », nombre d’ordinateurs et de téléphones autorisés par personne, prise en compte des sous-lieux.
- **Statuts de GLPI** : statuts du matériel en service (aucun : tous), statuts du matériel partagé (son utilisateur n’est pas contrôlé), statut posé sur le matériel à récupérer, statut posé sur le matériel muet.
- **Alertes** : adresse qui reçoit, après chaque analyse, les nouvelles anomalies de gravité haute. Vide : aucun e-mail.

## Matériel à récupérer

Suivi › À récupérer liste les personnes parties (désactivées ou supprimées dans GLPI) et celles dont tous les comptes AccessLife sont fermés, avec tout ce qui est encore à leur nom. « Récupéré » retire l’utilisateur de l’élément dans GLPI et pose le statut choisi pour le matériel à récupérer ; « Tout récupéré » fait de même pour toute la personne. La checklist s’imprime.

## Fiches de remise et de restitution

Depuis la fiche d’une personne (ou l’onglet Recoupement de sa fiche utilisateur, ou la checklist de récupération), « Fiche de remise » et « Fiche de restitution » produisent un PDF à signer avec le matériel à son nom : ordinateurs, téléphones, cartes SIM et lignes, avec marque et modèle, n° de série et n° d’inventaire, et une colonne « État / remarques ».

- Les éléments se cochent un par un ; la date et une remarque s’impriment sur la fiche.
- Le PDF peut être gardé dans les documents de l’utilisateur dans GLPI.
- Pour une restitution, une case retire en même temps l’utilisateur des éléments rendus.

Configuration › Fiches de remise règle, par entité : logo (PNG ou JPEG), nom et adresse de l’organisation, couleur, titres et textes des deux fiches, libellés des signatures et pied de page. Les textes acceptent les variables `{person}`, `{date}`, `{organisation}`, `{entity}` (ou `{personne}`, `{entite}`). Deux boutons donnent un aperçu avant d’enregistrer.

## Règles de nommage

Dans Configuration › Règles et seuils, une règle de nommage fixe le nom attendu d’un type de matériel avec des variables : `{LASTNAME}` (nom de famille en majuscules), `{Lastname}`, `{lastname}`, `{FIRSTNAME}`, `{Firstname}`, `{firstname}`, `{F}` (initiale du prénom), `{LOGIN}`, `{login}`, `{LOCATION}` (lieu du matériel), `{N}` (un nombre), `{*}` (n’importe quoi). Équivalents en français : `{NOM}`, `{Nom}`, `{nom}`, `{PRENOM}`, `{Prenom}`, `{prenom}`, `{P}`, `{p}`, `{IDENTIFIANT}`, `{identifiant}`, `{LIEU}`.

Exemples : `{NOM}` donne « DUPONT » ; `PC-{NOM}-{N}` accepte « PC-DUPONT-1 », « PC-DUPONT-2 »… Par défaut, les accents sont retirés et les espaces deviennent des tirets. Quand le nom attendu est unique (sans `{N}` ni `{*}`) et libre, l’anomalie propose « Renommer avec le nom attendu ».

## Liens avec les autres plugins

AssetMatch fonctionne seul. Quand ces plugins sont actifs, il lit leurs données sans jamais y écrire (Configuration › Intégrations permet de couper chaque lien) :

| Plugin | Ce qu’il apporte |
| --- | --- |
| AccessLife | Comptes de la personne (Microsoft 365, Google Workspace, serveurs, Keycloak, GLPI) sur sa fiche ; règle « Comptes fermés, matériel encore attribué ». |
| Annuaire | Services de la personne sur sa fiche. |
| PlaceMap | Badge « Sur le plan » qui ouvre le plan du lieu centré sur le matériel. |
| DeskPolicy | Conformité de chaque ordinateur aux stratégies des postes. |
| Réservations (GLPI, ResaPlanner) | Le matériel ouvert aux réservations est traité comme partagé : pas d’anomalie « sans utilisateur ». |

## MDM (Samsung Knox Manage, fichier exporté)

Configuration › MDM relie un outil de gestion des téléphones. AssetMatch le lit sans jamais y écrire, puis rapproche chaque appareil d’un téléphone de GLPI par son IMEI ou son n° de série (dans le n° de série ou le n° d’inventaire de la fiche). L’utilisateur connu du MDM compte comme l’utilisateur vu sur le téléphone : les règles « Utilisateur réel différent » et « Matériel en service sans utilisateur » s’en servent.

- **Samsung Knox Manage** : créez un client API dans Knox Manage (Setting › Open API), puis saisissez la région du serveur (eu01 à eu07, us01, us02, ap01, ap02, ou une autre adresse https), l’identifiant client suivi de @ et du nom du tenant, et le mot de passe (gardé chiffré avec la clé de GLPI). « Tester la connexion » montre le nombre d’appareils et les champs envoyés par votre serveur, pour vérifier que l’IMEI, le n° de série et l’utilisateur sont bien lus. Les appareils sont relus chaque nuit avant l’analyse, ou à la demande.
- **Fichier exporté d’un MDM** (Headwind, TinyMDM ou autre) : importez un CSV (séparateur ; ou ,). Les colonnes sont reconnues par leur nom : IMEI, n° de série, modèle, utilisateur (identifiant ou e-mail), numéro de téléphone, dernière synchronisation. Un nouvel import remplace la liste.

Une connexion appartient à l’entité active et peut couvrir ses sous-entités. Sur la page Matériel et la fiche d’une personne, un badge « MDM » signale les téléphones gérés.

## Droits

Le droit « Recoupement du parc » se règle sur les profils GLPI (Administration › Profils) :

- **Lecture** : tableau de bord, personnes, matériel, anomalies, suivi et onglets des fiches ;
- **Écriture** : en plus, corriger, écarter, créer des tickets, lancer l’analyse, configurer et gérer les accès nominatifs.

Les **accès nominatifs** (Configuration › Accès nominatifs) donnent à une personne un niveau qui remplace celui de son profil.

## Licence

Le plugin fonctionne avec une clé de licence, saisie dans Configuration › Licence. Sans clé valide, seule cette page est accessible.
