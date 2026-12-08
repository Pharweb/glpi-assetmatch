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

## Droits

Le droit « Recoupement du parc » se règle sur les profils GLPI (Administration › Profils) :

- **Lecture** : tableau de bord, personnes, matériel, anomalies, suivi et onglets des fiches ;
- **Écriture** : en plus, corriger, écarter, créer des tickets, lancer l’analyse, configurer et gérer les accès nominatifs.

Les **accès nominatifs** (Configuration › Accès nominatifs) donnent à une personne un niveau qui remplace celui de son profil.

## Licence

Le plugin fonctionne avec une clé de licence, saisie dans Configuration › Licence. Sans clé valide, seule cette page est accessible.
