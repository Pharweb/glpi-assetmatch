# Recoupement du parc

AssetMatch confronte ce que GLPI dit de chaque matériel (utilisateur attribué, lieu, statut) à ce que l’agent d’inventaire voit réellement (personne connectée, dernier inventaire), et relie les cartes SIM, les lignes et les personnes. Chaque écart devient une anomalie, avec son motif et la solution proposée.

Le plugin ne modifie rien dans GLPI sans un clic d’un administrateur et une confirmation.

## Les pages

| Page | Ce qu’elle montre |
| --- | --- |
| Tableau de bord | Matériel contrôlé, taux de matériel complet, anomalies ouvertes par gravité, matériel à récupérer, matériel muet, garanties qui expirent sous 90 jours ; évolution sur 30 jours, 6 mois ou 12 mois ; répartition par règle, par lieu et par ancienneté ; qualité des données (part du matériel avec un utilisateur, un lieu, un n° de série exploitable, un statut, un inventaire récent, un agent à jour, chaque ligne ouvrant la liste du matériel concerné) ; par entité, les anomalies sur le matériel et celles sur les personnes. Les tuiles, les lieux et les entités s’ouvrent d’un clic sur la liste filtrée. Un bandeau rappelle de choisir les statuts du matériel en service tant que ce n’est pas fait, un autre signale les propositions de recoupement à valider. Le bouton « Rapport PDF » télécharge le rapport du parc des entités actives. |
| Personnes | Pour chaque personne : ordinateurs, téléphones, cartes SIM, lignes et anomalies. La fiche d’une personne distingue le matériel **attribué** de celui où l’agent la voit **connectée**, et montre le matériel que les propositions lui donnent. Tri par colonne, filtre des comptes partagés. |
| Matériel | Tous les ordinateurs et téléphones avec l’utilisateur attribué, l’utilisateur vu par l’agent, le lieu, le statut, le dernier inventaire et l’agent d’inventaire (GLPI Agent ou FusionInventory, avec sa version). Filtres : anomalies (sans utilisateur, utilisé par un autre, muet, session générique), qualité des données (complet, sans lieu, sans n° de série exploitable, sans statut, agent obsolète, FusionInventory), entité, lieu, statut. Tri par colonne. |
| Anomalies | Liste filtrable (état, règle, gravité, type) avec les actions. |
| Propositions | Trois onglets : les utilisateurs à attribuer (matériel sans utilisateur ou au nom d’une personne partie, avec la personne qui l’a le plus probablement et les indices trouvés), les lieux à poser (matériel sans lieu, d’après le réseau de son adresse ou le lieu de son utilisateur) et les statuts à poser (matériel sans statut inventorié récemment, matériel muet depuis plus d’un an). À valider ou refuser. |
| Suivi | Journal des actions (qui, quand, avant et après), anomalies corrigées ou résolues, exceptions. |
| Configuration | Règles et seuils par entité, accès nominatifs, ce guide, licence. |

Un onglet **Recoupement** s’ajoute aussi sur les fiches des utilisateurs, ordinateurs, téléphones et lignes.

## L’analyse

L’action automatique « Analyse du parc (recoupement) » tourne chaque nuit, entre 1 h et 6 h. Elle peut aussi être lancée depuis le tableau de bord (« Lancer l’analyse maintenant »). Chaque analyse enregistre les compteurs du jour : les graphes se remplissent au fil des jours.

L’utilisateur vu par l’agent vient du champ « Contact » remonté par l’inventaire (`identifiant`, `DOMAINE\identifiant`, `identifiant@domaine` ou adresse e-mail), rapproché de l’identifiant ou de l’adresse e-mail d’un utilisateur GLPI. Une session au nom de la personne (`Prénom Nom@POSTE`, `P.Nom@POSTE`) est aussi rapprochée par le prénom et le nom, sans tenir compte des accents ni de la casse, seulement quand une seule personne active porte ce nom.

La date du dernier inventaire et celle du dernier contact de l’agent viennent de l’inventaire natif de GLPI : les postes inventoriés par GLPI Agent comme par FusionInventory sont pris en compte.

Chaque analyse garde aussi, jour par jour, le compte Windows vu sur chaque matériel (historique de 120 jours) : la personne vue le plus souvent sur 30 jours devient un indice des propositions, même quand la session du jour est sur un autre compte. Là où la validation automatique est activée, l’analyse de nuit valide ensuite les propositions sûres, puis se relance.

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
| Agent d’inventaire obsolète | Ordinateurs, téléphones en service | Basse | — |
| Session sur un compte générique | Ordinateurs, téléphones en service | Basse | — |
| Matériel sans statut | Ordinateurs, téléphones | Basse | Poser le statut choisi pour le matériel sans statut |
| Lieu différent de celui de son réseau | Ordinateurs, téléphones en service (réseaux définis) | Basse | Donner au matériel le lieu de son réseau |
| Lieu créé en double | Lieux | Basse | — (fusionner les lieux dans GLPI) |
| Windows hors support | Ordinateurs | Moyenne | — (passer à Windows 11 ou remplacer) |
| Ordinateur à renouveler | Ordinateurs | Basse | — (prévoir le remplacement) |
| Hors service mais inventorié | Ordinateurs, téléphones | Moyenne | Remettre en service |
| Deux agents d’inventaire sur le poste | Ordinateurs en service | Moyenne | — (désinstaller FusionInventory Agent) |
| Agent sans déploiement | Ordinateurs en service | Moyenne | — (réinstaller GLPI Agent avec le déploiement) |
| Agent au nom d’un autre poste (désactivée par défaut) | Ordinateurs en service | Basse | — |

« Utilisateur réel différent » reste **sous surveillance** pendant le seuil réglé (30 jours par défaut) avant de s’ouvrir : un prêt de quelques jours ne déclenche rien.

Une personne « partie » est un utilisateur GLPI désactivé ou supprimé.

« Agent d’inventaire obsolète » signale le matériel inventorié par FusionInventory, qui n’est plus maintenu, ou par un GLPI Agent plus ancien que la version minimale choisie. « Session sur un compte générique » signale une session sur un compte Windows partagé (Utilisateur, Admin…) : personne ne peut être identifié comme utilisateur du poste.

« Windows hors support » signale un ordinateur sous Windows 7, 8.1 ou 10 : Microsoft a arrêté le support de Windows 7 le 14 janvier 2020, de Windows 8.1 le 10 janvier 2023 et de Windows 10 le 14 octobre 2025 (source : microsoft.com/windows/end-of-support). Un Windows 10 sous mises à jour de sécurité étendues (ESU) n’est pas signalé jusqu’à la date de fin indiquée dans la configuration. La version vient du nom du système dans l’inventaire, sinon de sa version, sinon de son noyau (10.0.22000 et plus : Windows 11). Windows Server, macOS et Linux ne sont pas jugés. « Ordinateur à renouveler » signale un ordinateur plus ancien que l’âge choisi (6 ans par défaut, d’après la date d’achat, sinon de mise en service, sinon la création de la fiche) ou qui a moins de mémoire que le minimum choisi (8 Go par défaut). Le tableau de bord les regroupe par lieu pour préparer le budget. Pour un Windows hors support, le processeur dit s’il peut passer à Windows 11, d’après les listes publiées par Microsoft (learn.microsoft.com, « Windows 11 supported Intel / AMD processors ») : Intel Core de 8e génération et plus, AMD Ryzen 2000 de bureau et plus (hors Ryzen 2000 à graphique intégré). Le TPM 2.0 n’est pas dans l’inventaire. Un ordinateur Windows au processeur non accepté compte aussi comme « à renouveler » (option de la configuration). Ces deux règles ne rendent pas un matériel incomplet : elles parlent de son âge, pas de ses données. Le bouton « Plan de renouvellement (CSV) » exporte ces ordinateurs avec l’âge, la mémoire, le système, le processeur, l’entité, le lieu et l’utilisateur. « Hors service mais inventorié » signale un matériel dont le statut n’est pas en service (inactif, en stock…) mais qui a envoyé un inventaire dans le délai du matériel muet : il est utilisé et sort de tous les contrôles. La correction lui donne le statut du matériel sans statut, sinon le premier statut en service. Dans la configuration, « Comptes des techniciens » liste les identifiants GLPI dont les sessions (maintenance) ne servent jamais à proposer un utilisateur, et « Un matériel attribué a le lieu de son utilisateur » sert aux personnes qui se déplacent entre les sites : le réseau ne donne plus le lieu que du matériel sans utilisateur. Quand une règle est choisie dans Anomalies, son explication s’affiche une fois au-dessus de la liste. Dans Suivi › À récupérer, chaque matériel montre son dernier inventaire et, s’il est utilisé par une autre personne présente, qu’il est à lui attribuer plutôt qu’à récupérer. Le tableau de bord regroupe aussi les agents d’inventaire à mettre à jour, avec un lien vers DeskPolicy s’il est installé. Dans Anomalies, l’affichage « Par matériel » montre une ligne par matériel, avec toutes ses anomalies, les plus graves en premier. « Deux agents d’inventaire sur le poste » signale un ordinateur dont la liste des programmes contient à la fois FusionInventory Agent et GLPI Agent : GLPI ne garde qu’un agent par fiche, chaque inventaire de l’un supprime l’autre et les tâches de GLPI Inventory qui attendaient l’agent supprimé sont annulées. « Agent sans déploiement » signale un GLPI Agent, inventorié dans le délai du matériel muet, qui déclare ne pas avoir de module de déploiement (GLPI recopie ce réglage à chaque contact de l’agent) : aucun paquet de GLPI Inventory ne peut l’atteindre. « Agent au nom d’un autre poste », désactivée par défaut, compare le nom de l’agent, fixé à son installation (NOM-AAAA-MM-JJ-hh-mm-ss), au nom de la fiche : poste renommé, réattribué ou issu d’une image copiée. Elle ne rend pas un matériel incomplet.

## Les actions sur une anomalie

Sans filtre, la page Anomalies commence par un écran de tri : une carte par règle, avec le nombre d’anomalies ouvertes, celles trouvées ces 7 derniers jours, et un seul bouton. « Corriger les N » quand toutes ont une correction automatique qui ne change qu’un statut (matériel muet, sans statut, hors service mais inventorié ; une confirmation est demandée), « Traiter » pour les autres corrections (personne partie, lieu…), à décider ligne par ligne, « Voir » quand la règle n’a pas de correction. Au-dessus, une ligne résume les 7 derniers jours : anomalies réglées, actions effectuées, nouvelles anomalies. L’interrupteur « Nouvelles » ne garde que les anomalies trouvées ces 7 derniers jours. Dans la liste, chaque ligne a un seul bouton visible, « Corriger » ; les autres actions sont dans le menu « ⋯ ».

- **Corriger** : applique la correction dans GLPI, après confirmation. Les droits GLPI de la personne sont vérifiés et la modification apparaît dans l’historique de l’élément.
- **⋯ › Ignorer** : l’anomalie est mise de côté tant que la situation ne change pas. Si elle change (autre utilisateur détecté, autre lieu), une nouvelle anomalie s’ouvre.
- **⋯ › Exception** : la règle ne s’applique plus à cet élément, quelle que soit la situation (PC partagé, personne autorisée à avoir deux téléphones). Les exceptions se retirent dans Suivi › Exceptions.
- **⋯ › Créer un ticket** : crée un ticket GLPI avec le motif et la solution, lié au matériel. Aucun ticket n’est créé automatiquement.

Les cases à cocher permettent de corriger, ignorer ou mettre en exception plusieurs anomalies à la fois. Un motif est obligatoire pour écarter. Quand le filtre compte plus d’anomalies que la page, la case « Les N anomalies du filtre » applique l’action à toutes (2 000 au plus à la fois). Les filtres des listes s’appliquent dès qu’un choix change, et 0,5 seconde après la dernière touche dans le champ de recherche.

Une anomalie qui n’est plus trouvée par l’analyse passe en « Résolue ».

## La configuration

Les réglages se font **par entité** (un client par entité). Une entité sans réglages propres suit son parent le plus proche, puis les valeurs par défaut. « Suivre de nouveau le parent » retire les réglages de l’entité.

- **Règles** : chaque règle s’active ou se désactive, et sa gravité se règle.
- **Seuils** : types de matériel contrôlés, délai avant l’alerte « utilisateur réel différent », délai avant « matériel muet », nombre d’ordinateurs et de téléphones autorisés par personne, prise en compte des sous-lieux.
- **Statuts de GLPI** : statuts du matériel en service (aucun : tous), statuts du matériel partagé (son utilisateur n’est pas contrôlé), statut posé sur le matériel à récupérer, statut posé sur le matériel muet, statut posé sur le matériel sans statut. Les deux listes proposent « (Sans statut) » : choisissez-le avec vos statuts en service si l’inventaire crée des fiches sans statut, sinon ce matériel sort des contrôles.
- **Agents d’inventaire et sessions** : FusionInventory compté comme obsolète (oui par défaut), version minimale de GLPI Agent (vide : toutes), comptes Windows génériques (un par ligne).
- **Cycle de vie des ordinateurs** : date de fin des mises à jour de sécurité étendues de Windows 10 (vide : pas d’abonnement), âge à partir duquel un ordinateur est à renouveler, mémoire minimale. 0 : le critère n’est pas contrôlé.
- **Alertes** : adresse qui reçoit, après chaque analyse, les nouvelles anomalies de gravité haute. Vide : aucun e-mail.
- **Réseaux des lieux** : plages d’adresses (`192.168.10.0/24`, ou une adresse seule) et le lieu de chacune. Le réseau le plus précis l’emporte. Ils servent aux propositions de lieu et à la règle « Lieu différent de celui de son réseau ». L’adresse vient des cartes réseau de l’inventaire, ou de la dernière adresse de l’agent. Avec le plugin Adressages IP, ses plages sont lues en plus (Configuration › Intégrations) : le lieu est celui de la plage, ou sinon le lieu de GLPI qui porte le nom de la plage ; la liste montre les plages lues et celles sans lieu trouvé. Seules les adresses du matériel inventorié récemment (délai du matériel muet) comptent. Deux lieux de GLPI au même nom complet sont traités comme un seul lieu.
- **Rapport mensuel** : adresses (séparées par des virgules) qui reçoivent le 1er de chaque mois le rapport PDF de l’entité et de ses sous-entités. Vide : pas d’envoi.
- **Validation automatique des propositions** : attribuer les utilisateurs proposés en confiance haute (seulement sans indice ancien ni autre personne proche) et poser les lieux proposés (seulement quand le réseau et l’utilisateur ne se contredisent pas). Un lieu déjà renseigné n’est jamais changé automatiquement. Désactivé par défaut. Chaque modification s’inscrit dans Suivi › Actions (« Proposition validée automatiquement ») et dans l’historique du matériel ; un récapitulatif part à l’adresse des alertes.

## Propositions de recoupement

La page Propositions cherche, pour chaque matériel en service sans utilisateur ou encore au nom d’une personne partie, la personne qui l’a le plus probablement. Elle s’appuie sur des indices, chacun avec un poids :

| Indice | Poids |
| --- | --- |
| Session vue par l’agent, par identifiant ou e-mail | 60 |
| Session sur un compte de la personne dans AccessLife (identifiant ou e-mail Microsoft 365, Google…) | 60 |
| Utilisateur du téléphone ou de l’ordinateur dans le MDM (Knox, Intune…) | 55 |
| Personne vue le plus souvent sur 30 jours (au moins 10 jours) | 50 |
| Personne vue le plus souvent sur 30 jours (3 à 9 jours) | 30 |
| Session au nom de la personne | 45 |
| Matériel nommé exactement d’après le nom de famille (une seule personne porte ce nom) | 40 |
| Nom de famille dans le nom du matériel (une seule personne porte ce nom) | 30 |
| Ancien utilisateur dans l’historique du matériel | 20 |
| Même lieu que le matériel (en plus d’un autre indice) | 10 |
| Aucun autre matériel de ce type (en plus d’un autre indice) | 10 |

Une proposition apparaît à partir de 30 points. La confiance est haute à partir de 70, moyenne à partir de 45, basse en dessous. Elle est aussi basse quand une deuxième personne arrive à moins de 10 points, ou quand un indice désigne une autre personne (« Indice contradictoire », avec l’indice en cause). Quand le dernier inventaire est plus ancien que le seuil du matériel muet, la confiance ne dépasse pas « moyenne » et un badge « Indice ancien » le signale.

Ne sont jamais proposés : les personnes parties, les comptes marqués comme partagés, et les comptes dont le nom de famille est aussi le nom d’une entité (par exemple « Accueil » + nom du client).

- **Valider** attribue le matériel à la personne dans GLPI (droits vérifiés, historique de l’élément gardé) et ferme les anomalies « sans utilisateur », « personne partie » et « utilisateur réel différent » de ce matériel. Avec l’interrupteur « Donner aussi au matériel le lieu de la personne », le matériel prend en même temps le lieu de la personne. Après une validation, un lien mène à la fiche de remise de la personne.
- L’onglet **Lieux à poser** propose, pour le matériel sans lieu, le lieu du réseau de son adresse (Configuration › Réseaux des lieux), ou à défaut le lieu de son utilisateur. Quand le lieu de l’utilisateur est différent, il est signalé. Le matériel partagé (poste d’une salle, d’un accueil, poste technique) reçoit aussi une proposition. Le matériel de prêt (Configuration › Statuts du matériel de prêt) se déplace : son réseau n’est pas utilisé, il reçoit son lieu de prêt, c’est-à-dire le lieu cité dans son nom (« PC-Pret-Lyon2 » → lieu « Lyon ») ; sans lieu dans son nom, rien n’est proposé. Le contrôle « Lieu différent de celui de son réseau » ne s’applique pas au matériel de prêt. Un matériel réservable est traité comme du matériel de prêt.
- L’onglet **Statuts à poser** propose le statut choisi pour le matériel sans statut (matériel inventorié récemment) et le statut choisi pour le matériel muet (aucun inventaire depuis plus d’un an). Il propose aussi le « statut du matériel sorti du parc » (le rebut, par exemple) pour un matériel déjà hors service qui n’a envoyé aucun inventaire depuis le nombre d’années choisi (3 par défaut) ; sans statut choisi, rien n’est proposé. Valider pose le statut et ferme l’anomalie correspondante. Une fiche au rebut garde son historique ; la corbeille et la purge restent à réserver aux fiches en double ou créées par erreur.
- **Refuser** : cette personne n’est plus proposée pour ce matériel. Un lien en bas de page refait les propositions refusées.
- Les cases à cocher valident ou refusent plusieurs propositions à la fois. Chaque décision s’inscrit dans Suivi › Actions.

Rien ne change dans GLPI tant qu’une proposition n’est pas validée. La fiche d’une personne montre aussi les propositions qui la concernent, avec les mêmes boutons.

## Comptes partagés

Certains comptes GLPI ne sont pas des personnes (ANIMATION, ATELIER, Accueil…, syndicats, administrateur). Sur la page Personnes, le filtre « Comptes probablement partagés » liste les comptes sans prénom, au nom générique ou au nom d’une entité ; « Marquer comme partagé » (aussi sur la fiche de la personne) les retire des propositions et de la règle « Plusieurs matériels du même type ». « Pas partagé » annule.

## Export

Les pages Matériel, Anomalies et Propositions s’exportent en CSV (séparateur point-virgule, UTF-8), avec les filtres en cours.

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
| Adressages IP | Plages d’adresses de chaque lieu, lues comme réseaux des lieux. |
| DeskPolicy | Conformité de chaque ordinateur aux stratégies des postes. |
| Réservations (GLPI, ResaPlanner) | Le matériel ouvert aux réservations est traité comme partagé : pas d’anomalie « sans utilisateur ». |

## MDM (Samsung Knox Manage, Microsoft Intune, fichier exporté)

Configuration › MDM relie un outil de gestion des téléphones. AssetMatch le lit sans jamais y écrire, puis rapproche chaque appareil d’un téléphone de GLPI par son IMEI ou son n° de série (dans le n° de série ou le n° d’inventaire de la fiche). L’utilisateur connu du MDM compte comme l’utilisateur vu sur le téléphone : les règles « Utilisateur réel différent » et « Matériel en service sans utilisateur » s’en servent.

- **Samsung Knox Manage** : créez un client API dans Knox Manage (Setting › Open API), puis saisissez la région du serveur (eu01 à eu07, us01, us02, ap01, ap02, ou une autre adresse https), l’identifiant client suivi de @ et du nom du tenant, et le mot de passe (gardé chiffré avec la clé de GLPI). « Tester la connexion » montre le nombre d’appareils et les champs envoyés par votre serveur, pour vérifier que l’IMEI, le n° de série et l’utilisateur sont bien lus. Les appareils sont relus chaque nuit avant l’analyse, ou à la demande.
- **Fichier exporté d’un MDM** (Headwind, TinyMDM ou autre) : importez un CSV (séparateur ; ou ,). Les colonnes sont reconnues par leur nom : IMEI, n° de série, modèle, utilisateur (identifiant ou e-mail), numéro de téléphone, dernière synchronisation. Un nouvel import remplace la liste.
- **Microsoft Intune (avec AccessLife)** : Intune est lu avec l’application d’une connexion Microsoft 365 d’AccessLife ; rien n’est enregistré dans AssetMatch. L’application a besoin de la permission `DeviceManagementManagedDevices.Read.All` (Microsoft Graph, application, consentement d’un administrateur). Les téléphones sont rapprochés par IMEI ou n° de série, les ordinateurs par n° de série : l’utilisateur Intune compte comme indice des propositions.

Une connexion appartient à l’entité active et peut couvrir ses sous-entités. Sur la page Matériel et la fiche d’une personne, un badge « MDM » signale les téléphones gérés.

## Rapport mensuel

Le rapport PDF reprend, pour une entité et ses sous-entités : le nombre de matériels, d’anomalies ouvertes et de propositions, la qualité des données, l’évolution sur six mois (dernière analyse de chaque mois), les anomalies ouvertes par contrôle et les anomalies hautes les plus récentes. Il prend le logo, la couleur et le nom de l’organisation des fiches de remise.

Il se télécharge à tout moment depuis le tableau de bord (« Rapport PDF »). L’action automatique « Rapport mensuel du parc » l’envoie aussi le 1er de chaque mois aux adresses choisies dans la configuration de l’entité (expéditeur : l’adresse d’administration de GLPI).

## Droits

Le droit « Recoupement du parc » se règle sur les profils GLPI (Administration › Profils) :

- **Lecture** : tableau de bord, personnes, matériel, anomalies, suivi et onglets des fiches ;
- **Écriture** : en plus, corriger, écarter, créer des tickets, lancer l’analyse, configurer et gérer les accès nominatifs.

Les **accès nominatifs** (Configuration › Accès nominatifs) donnent à une personne un niveau qui remplace celui de son profil.

## Licence

Le plugin fonctionne avec une clé de licence, saisie dans Configuration › Licence. Sans clé valide, seule cette page est accessible.
