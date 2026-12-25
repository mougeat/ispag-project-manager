# Backlog ISPAG

## Rôle « Représentant ISPAG » (Suisse allemande)

**Idée (3 décembre 2026)** : donner à un représentant externe en Suisse allemande un accès à la plateforme, avec des droits différents de « Vente ISPAG ». Il vend les réservoirs contre une commission. Rien n'est construit ni vérifié dans le code.

Voir aussi (documents du projet) : `backlog-commissions-commerciaux.md` (primes et marge fiable), `backlog-prix-revendeur.md` (coefficient revendeur 1,6), `backlog-coefficients-vente.md`.

### Décisions prises
- Nouveau rôle utilisateur distinct de « Vente ISPAG ». Nom à choisir : Cyril a hésité entre « revendeur » et « représentant ». **Remarque de Claude : éviter « revendeur »**, car le CRM utilise déjà « offre revendeur » (coefficient 1,6) pour des clients qui achètent pour revendre. « Représentant ISPAG » évite la confusion.
- ISPAG fixe le prix. Le représentant ne calcule jamais rien lui-même.
- Il saisit la demande du client, ISPAG chiffre.
- Sur la page projet, il voit uniquement : prix de vente brut, rabais client, prix net. Rien d'autre.
- La commission n'est pas affichée au représentant sur la page projet.

### Décisions reportées
- Mode de calcul de la commission (pourcentage fixe du prix de vente, ou dépendant de la marge). Pas de calcul pour l'instant. À noter : si elle dépend de la marge, il pourrait la déduire en la voyant.
- Prérequis connu côté marge : la marge par projet n'est pas fiable aujourd'hui (coûts d'achat incomplets, devises non converties). Une commission indexée sur la marge dépend de ce chantier.

### Périmètre d'accès (précisé le 3 décembre 2026)
- Il ne voit pas l'ensemble des projets ISPAG.
- Il a accès au CRM, mais uniquement à ses clients et à ses projets, tels qu'ISPAG les lui attribue.
- Interface en allemand, « probablement » selon Cyril (à confirmer).

### Points de vigilance
- Le prix brut doit venir d'une règle côté serveur.
- Les données d'achat, de gain et de marge doivent être fermées côté serveur (requêtes AJAX / REST, exports), pas seulement masquées à l'écran.
- Pages et sorties à vérifier : fiche projet, tableau de bord, PDF, configurateur ispag-tank-builder, ispag-achats, ispag-stock.
- Le cloisonnement « ses clients seulement » doit aussi être serveur : listes, recherche, exports, notifications, e-mails et variables de workflow ne doivent rien montrer d'autre. Toute requête « contacts d'une entreprise » passe par `ISPAG_Crm_Company_Language::contact_ids_of_company()` (règle du backlog CRM).
- Les champs `same_name_*` des workflows et autres alertes internes peuvent citer des deals d'autres clients : à vérifier pour ce rôle.

### Questions ouvertes
- Accès au configurateur ispag-tank-builder et au stock : non précisé.
- Comment attribue-t-on un client ou un projet à un représentant (champ propriétaire, liste manuelle) ?
- Phrase interrompue à l'oral (« assez co… ») : à clarifier avec Cyril.
- Le rabais client est-il fixé par ISPAG ou proposé par le représentant ? Non dit.
- Contrat et statut (indépendant, mandat) : hors périmètre technique, à ne pas oublier.

## Liste de prix : place dans les colonnes « Raccords » des données techniques

**Idée (11 décembre 2026)** : avec 9 articles par tableau, une colonne fait environ 12 mm utiles en 8.5 pt. Déjà fait (PR « raccords sans 1 × ») : « 1 × » n'est plus écrit et une ligne trop longue est écrite serrée (« 2×1¼" », « 120/180mm »). Pistes si cela ne suffit pas, rien n'est construit :
- Mettre l'unité dans le libellé (« Bride de révision [mm] ») et ne garder que les chiffres dans les cellules.
- Autoriser une cellule sur deux lignes (ligne plus haute) plutôt que la couper « ... ».
- Passer à 8 articles par tableau quand une ligne ne tient pas.

## Liste de prix : données techniques communes à deux types identiques

**Idée (11 décembre 2026)** : les accumulateurs PF 4 bar et 6 bar ont les mêmes données techniques, seule la pression change (et le prix). Aujourd'hui deux chapitres de données techniques presque identiques (4 pages). Piste, rien n'est construit : quand deux sous-familles d'un même parent ont les mêmes articles (mêmes volumes) et les mêmes valeurs hormis la pression, n'imprimer qu'une seule fois les données techniques, titre du type parent, ligne « Pression nominale » écrite « 4 / 6 ». Validé par Cyril le 11.12.2026, construit en règle automatique (sous-familles d'un même parent qui se suivent dans une suite « même page »).

## Liste de prix : réservoirs sur mesure, soudure et isolation sur site

**Idée (11 décembre 2026, « peut-être »)** : ajouter à la liste de prix les réservoirs sur mesure (inox et acier, dimensionnement), la soudure sur site, l'isolation sur site et un formulaire de demande d'offre, comme dans le catalogue actuel des réservoirs. Le sommaire de ce catalogue a un niveau « section » au-dessus des chapitres : titre gris en majuscules avec filet pointillé (« RÉSERVOIR ET INGÉNIERIE », « SERVICE SUR SITE », « FORMULAIRE »).

Rien n'est construit. Points connus :
- Le sommaire sait déjà afficher ce niveau : c'est la rubrique de matériau (petites capitales grises et filet, version sobre). Il faudrait un groupe « section » choisi sur le type de prestation au lieu du matériau.
- Place : le sommaire resserré (PR 601) laisse environ 15 mm libres. Environ 3 sections, 5 chapitres et 2 sous-chapitres de plus demandent environ 80 mm : le sommaire repasserait sur 2 pages. À décider : 2 pages assumées, ou sommaire sur deux colonnes.
- Prix : un réservoir sur mesure n'a pas de prix catalogue. Il faudrait des pages de texte (pages construites) ou un barème, à définir avec Cyril.

## Liste de prix en ligne : suites possibles

**Contexte (12 décembre 2026)** : la liste de prix se feuillette en ligne (shortcode `[ispag_price_list_online]`, interrupteur dans ISPAG Settings, publication depuis Price list check). Idées notées, rien n'est construit :
- Héberger pdf.js dans le plugin au lieu de le charger depuis cdnjs (pas de dépendance à un site externe, mais environ 1 Mo de plus dans le dépôt).
- Rendre cliquables dans la visionneuse les liens du PDF (numéros de l'index, sommaire, QR / liens du configurateur) : aujourd'hui ils ne marchent que dans le PDF téléchargé.
- Prix revendeur : un revendeur connecté voit aujourd'hui les prix de vente de la liste (décision de Cyril). Une version avec prix revendeur demanderait une troisième publication et un rôle « revendeur » reconnu.
- Version italienne : la page italienne affiche la liste en français (pas de liste IT).
- Statistiques de consultation (qui a ouvert la liste, combien de pages vues), utiles pour le suivi commercial.
- Publication automatique à chaque changement de prix (aujourd'hui : bouton « Publish online » à relancer).

## Éditeur des pages de la liste de prix : suites possibles

**Idées (13 décembre 2026)**, après la refonte de l'éditeur (page « Pages de la liste de prix », une page à la fois, blocs repliés, une langue à la fois). Rien n'est construit.
- Aperçu PDF mis à jour sans enregistrer (aperçu du brouillon envoyé en AJAX), ou enregistrement automatique.
- Bouton « copier le français » dans une langue vide, pour partir du texte FR avant de traduire.
- Glisser-déposer des pages dans la liste (aujourd'hui : flèches monter / descendre dans un même chapitre).
- Même éditeur pour les « pages construites » et les tableaux de capacités, qui restent sur la page de contrôle.

**Idées (13 décembre 2026)**, après l'outil « Remove warranty mentions » (PR #644). Rien n'est construit.
- Étendre la recherche aux pages en blocs de la liste de prix (textes de chapitre libres) et aux modèles de mails / paragraphes d'offre, toujours sans toucher aux CGV.
- Outil générique « rechercher / remplacer dans les descriptions » (toutes langues, aperçu, annulation), réutilisant la même mécanique pour les corrections de la relecture (graphie des normes, matières).
- Contrôle dans « Price list check » : avertissement si une description contient de nouveau une durée de garantie.

## Formulaire public de demande d'offre (13.12.2026)
- Pièces jointes : aujourd'hui dans la médiathèque (adresse publique devinable) ; dossier privé si des plans confidentiels arrivent.
- Libellés des listes du formulaire (catalogue du tank builder) en une seule langue : prévoir leurs traductions DE/IT.
- Owner d'un contact créé par le formulaire : aucun (chef de projet = admin). Idée : attribution par région ou représentant.
- Confirmation au client : joindre le récapitulatif (réservoirs, piquages) ou un lien de suivi.
- Volume inconnu : proposer les capacités standard (tableau Ø × Hv de la liste de prix).

## Alerte « transport exceptionnel » (fenêtre réservoir) : suites possibles

**Constats (24 décembre 2026)**, lors de l'affichage de l'alerte dès le diamètre (tank-builder #257). Rien n'est construit.
- Langue : les textes de l'alerte viennent de `transport-rules.json`, en français pour tous. Les traductions FR/DE/IT existent déjà (`ISPAG_TRANSPORT.messages`) mais ne servent que si ce fichier ne se charge pas.

## Liste de prix : symboles hors Windows-1252 (λ, ≤, ≥)

**Idée (14 décembre 2026)** : le PDF de la liste de prix est écrit en Windows-1252 (FPDF, police Roboto). Les caractères grecs et mathématiques (λ de la conductivité, ≤, ≥) sont supprimés à l'impression. Le tableau des isolations écrit donc « Conductivité thermique » sans λ. Piste : dessiner ces symboles avec la police Symbol de FPDF, ou passer à une police Unicode (tFPDF). Rien n'est commencé.

## Droits projets et achats : suites possibles

**Idées (22 décembre 2026)**, après la séparation du droit « See projects and offers » (`view_projects`) et des droits d'achat. Rien n'est construit.
- « See own purchase orders » (`read_orders`) n'ouvre toujours pas la page des achats, qui demande « See all purchase orders ». Pour qu'un acheteur n'y voie que ses commandes, il faut d'abord retirer ce droit aux clients et ingénieurs, qui l'ont reçu quand il servait aux projets.
- Contrôler le projet dans toutes les actions AJAX qui ne reçoivent qu'un numéro d'article ou de document (aujourd'hui : fiche, modification, enregistrement et ligne d'article).

## Menus d'administration ISPAG : suites possibles

**Idées (22 décembre 2026)**, après le regroupement des pages dans « ISPAG CRM » et « ISPAG Settings » (classe `ISPAG_Admin_Groups`). Rien n'est construit.
- Aligner les titres des pages sur les onglets : plusieurs sont encore en anglais ou en français fixe (« Price list check », « ISPAG Suivi de crise »).
- Découper la page « Général » de ISPAG Settings (entreprise, commandes, prix, e-mails, IA) en onglets : tout est sur une seule longue page.

## Droits des comptes hors ISPAG : suites possibles

**Idées (24 décembre 2026)**, après le blocage de « Dossier suivi par » et de la suppression de documents pour les comptes externes. Rien n'est construit.
- Fait le 24.12.2026 : nom de groupe réservé à ISPAG ; adresse de livraison modifiable par un client sur ses projets.
- Fenêtre d'article d'une offre : un client y choisit encore le groupe de son article (texte libre). À fermer si les noms de groupe doivent rester entièrement à ISPAG.
- Liste « Dossier suivi par » : deux lignes vides (« Select... » et « Sélectionner... »), une seule suffit.

## Rôles des contacts dans le CRM : suites possibles

**Idées (24 décembre 2026)**, après la limite des rôles qu'un collaborateur ISPAG peut donner depuis la fiche contact (`ISPAG_Contact_Roles`, ispag-crm). Rien n'est construit.
- Protéger l'adresse e-mail des comptes administrateur et ISPAG : tout compte ayant « Manage projects and orders » peut la modifier depuis la fiche contact, puis demander un nouveau mot de passe et prendre le compte.
- Pouvoir retirer un seul rôle à un contact qui en a plusieurs, au lieu de tous les remplacer.

## Droit « Create articles » : suites possibles

**Idées (24 décembre 2026)**, après l'ajout du droit `create_articles` et la règle « un client ne modifie que les articles qu'il a créés ». Rien n'est construit.
- Laisser un client supprimer ou dupliquer ses propres articles tant que le projet est une offre (aujourd'hui, il faut « Manage projects and orders »).
- Afficher l'auteur de l'article dans la fiche, pour voir d'un coup d'œil ce qu'un client a ajouté.
- Prévenir le responsable du dossier par une notification dédiée quand un client ajoute un article.
- Rôle unique « Chef de projet » : une fois le transfert confirmé, supprimer les rôles `customer` et `client` et leurs restes dans le code.
- Page « Rights » : outil « Tester un compte » (compte + projet → droits effectifs et raison de l'absence d'un bouton), réservé à l'administrateur.

## Droit « See sales prices » : suites possibles

**Fait le 24 décembre 2026** (accord de Cyril) : articles standard, choix d'un article standard et note de calcul du projet exigent `display_sales_prices`.
- Ligne d'achat créée depuis un article standard : la fenêtre recopie le prix de **vente** du catalogue dans le prix d'achat. Reprendre plutôt le prix d'achat du fournisseur choisi.

## Transformation d'une offre en projet : suites possibles

**Idées (24 décembre 2026)**, après l'ajout des alertes « demandes d'achat manquantes » et « prix à 0 » (`ISPAG_Offer_Conversion_Check`). Rien n'est construit.
- Fait le 24.12.2026 : choix des variantes à commander à la transformation (les autres sont archivées).
- Variante qui remplace un article de base : aujourd'hui, archiver soi-même l'article remplacé avant la transformation. Un lien « remplace l'article X » le ferait tout seul.
- Contrôler aussi côté serveur le n° de commande ISPAG et la référence client (aujourd'hui vérifiés par la page seulement).

## Article d'un client rouvert après la demande d'achat : suites possibles

**Idées (24 décembre 2026)**, après l'ajout du message de blocage et de la demande de réouverture (`ISPAG_Edit_Unlock`). Rien n'est construit.
- Régénérer la demande d'achat d'un article qui a déjà une ligne d'achat remet le prix d'achat à 0 et l'état au début, mais ne met à jour ni la quantité ni le texte de la ligne (`ISPAG_Purchase_Request_Generator::refresh_existing_line()`). Les reprendre de l'article. Attention aux quantités réservées sur le stock.
- Ingénieurs et revendeurs : après la demande d'achat, le crayon disparaît sans explication. Leur proposer le même message et la même demande.

## Demande « passer la commande » : suites possibles

**Fait le 24 décembre 2026** (ispag-achats, `ISPAG_Achat_Order_Request`) : la personne qui prépare les achats demande à celle qui commande (réglage) de passer une ou plusieurs commandes. **Idées**, rien n'est construit :
- Relancer automatiquement une demande restée sans suite après quelques jours.
- Faire la demande depuis la page projet, juste après la génération des demandes d'achat.
- Commande réservée à la personne du réglage (décision du 24 décembre 2026, faite) : prévoir un remplaçant avec des dates, pour ne pas changer le réglage à la main pendant les vacances.
- Saisir le numéro de confirmation du fournisseur fait encore passer une demande d'achat à « Commande confirmée » automatiquement, quelle que soit la personne : à réserver aussi si besoin.
- Sécurité : les actions d'achat vérifient maintenant le droit côté serveur (`ISPAG_Achat_Manager::can_act_on_purchase()`). Reste à ajouter un jeton (nonce) au changement d'état, aux messages et à l'analyse de documents.

## Fenêtre réservoir : suites possibles

**Constats (24 décembre 2026)**, relevés dans le code. Rien n'est construit.
- Deux personnes sur le même article : celui qui enregistre en dernier écrase le travail de l'autre, sans avertissement. Contrôler à l'enregistrement si l'article a changé depuis l'ouverture de la fenêtre.
- Fait le 24.12.2026 : cuve hors catalogue, manteau et épaisseur proposés « sur demande », badge « Isolation à chiffrer » et alerte avant transformation en projet.
- Isolation « sur demande » : ISPAG ajoute la ligne à la main. Un bouton sur le badge pourrait la créer, liée à la cuve et avec le texte rempli.

## Coefficient et rabais d'office des nouvelles entreprises : suites possibles

**Fait le 24 décembre 2026** (ispag-crm, `ISPAG_Crm_Company_Default_Terms` ; réglage dans ISPAG Settings → New companies). **Constats et idées**, rien n'est construit :
- Une entreprise sans coefficient enregistré (bureau d'ingénieurs, entreprise ancienne jamais réglée) donne un coefficient de 1 à ses nouveaux projets (`get_coef_by_company_id`, défaut 1.00), et non le coefficient standard : prix de vente divisé par 2,8. Reprendre `wpcb_sales_coef` à la place.
- Revendeurs : à l'activation de l'interrupteur « Revendeur », proposer leur rabais (52 % décidé le 17.12.2026) au lieu des 45 % d'office.
- Lister les entreprises actives sans coefficient ni rabais, pour les compléter en une fois.

## Statistiques sur le site : suites possibles

**Fait le 24 décembre 2026** (ispag-project-dashboard, `ISPAG_Stats_Site_Page`) : rapport mensuel, travaux en cours, ingénieurs & concurrents et factures ouvertes sur une page du site. **Constats et idées**, rien n'est construit :
- À corriger en priorité : les rapports se fient encore aux anciens numéros d'étape des commandes fournisseur (19 = matériel reçu, 20 = facture validée). ispag-achats a depuis ajouté « Partiellement reçu » et « Facturé partiellement » : 19 = partiellement reçu, 20 = matériel reçu, 21 = facturé partiellement, 22 = facture validée. « Travaux en cours » compte donc le matériel reçu comme facture fournisseur reçue ; le contrôle douane et les statistiques fournisseurs et projets sont aussi touchés. Se fier à `ClassCss` plutôt qu'au numéro.
- Mettre aussi sur le site les autres rapports de « ISPAG stats » (fournisseurs, suivi des projets, performance commerciale, contrôle de facturation, planning des livraisons, mes rapports).
- Traduire le reste des textes d'ispag-project-dashboard (191 textes encore en anglais).

## Notifications de l'équipe ISPAG : suites possibles

**Fait le 24 décembre 2026** : un résumé des achats en attente par personne et par jour ouvrable, les demandes d'achat à la personne qui commande ; suivi des étapes de projet en cloche seule pour l'équipe ; un seul brouillon d'e-mail par étape ; préférences de la page Profil. **Constats et idées**, rien n'est construit :
- Fait le 24 décembre 2026 (`ISPAG_Delivery_Digest`) : les alertes de livraison, jamais envoyées, sont regroupées en un résumé par personne les matins ouvrables. Idée : prévenir aussi le client avant la livraison, avec un texte fait pour lui.
- « Projet à facturer » : un seul message par semaine avec la liste des projets, au lieu d'un par projet. Décider d'abord qui demande la facture.
- Relances d'offres automatiques : un seul rappel à 8 h avec la liste, au lieu d'un par tâche.
- Types affichés dans les préférences mais jamais envoyés : company_followup, form_submission, billing, email_notification, automation_workflow. À retirer de l'écran.
- E-mails sans réglage pour la personne : responsable en copie des séquences et des workflows. Prévoir une case dans son profil.

## Page Profil : suites possibles

**Fait le 24 décembre 2026** (ispag-crm, `ISPAG_Profile_Page`) : page refaite, une ligne par réglage qui s'ouvre sur place, enregistrement automatique. **Constats et idées**, rien n'est construit :
- Afficher la photo de l'utilisateur dans la barre du haut du nouveau thème (elle montre l'initiale).
- Choisir sa langue dans le profil (la langue du compte sert aux textes de l'IA).
- Créer le mot de passe d'application de l'iPhone directement dans la page, sans passer par l'administration WordPress.
- La fenêtre des préférences de la cloche garde son ancienne présentation : la remplacer par un lien vers la page Profil.
- Liste des entreprises en allemand et en italien : les noms des cantons restent en français (« Argovie », « Bâle-Ville »).

## Listes en pleine largeur sur iPad : suites possibles

**Fait le 24 décembre 2026** (ispag-crm, ispag-app-theme, ispag-project-manager) : tableau de tâches et listes sur toute la largeur à droite du menu. **Constats et idées**, rien n'est construit :
- Contacts et entreprises sur iPad debout : des colonnes secondaires sont masquées. Idée : laisser chacun choisir ses colonnes.
- « Contact list » et « Project list » s'affichent en anglais sur une page en français : le titre vient du nom de la page WordPress.
- Dates en anglais dans la liste des entreprises et le tableau de tâches (« December 24, 2026 », « Sat 26 Dec ») sur une page en français (vu en local).

## Même barre de recherche, filtres et tri sur toutes les listes : suites possibles

**Fait le 24 décembre 2026** (ispag-crm, ispag-project-manager, ispag-achats, ispag-stock) : contacts, entreprises, deals, tâches, modèles, projets, offres, achats, articles standard et stock. **Constats et idées**, rien n'est construit :
- Page Stock : tous ses textes restent en anglais, le plugin ispag-stock n'a aucune traduction. À traduire en français, allemand et italien.
- Projets : pas de tri par date de livraison (calcul trop lourd sur toute la liste).
- Projets : aucun message quand la liste est vide.
- Téléphone : les badges d'étape coupent les mots longs.
- Export CSV des articles standard : il ignore les filtres « Statut » et « Stock ».

## Lignes automatiques d'une cuve : suites (24 décembre 2026)

Constats faits en cherchant pourquoi l'isolation ne s'ajoutait plus (lecture du code, rien vérifié sur le vrai site).

- **Duplication d'un projet** (`replicate_article()`) : `linked_tank` et `IdArticleMaster` gardent les Id du projet d'origine. Les sous-articles copiés (capots, plaquette) n'ont donc plus d'article principal et n'apparaissent pas dans la copie. À faire : remplacer ces Id par ceux des articles copiés, puis vérifier les prix de la copie.
- **Soudure sans article correspondant** au catalogue (diamètre, matériau, nombre de soudures) : rien n'est ajouté et seul le journal le dit. À faire : un avertissement comme pour l'isolation.
- **Type d'isolation choisi sans épaisseur** : rien n'est ajouté et aucun message ne le dit.

## Panneau de la cloche : suites possibles

**Fait le 24 décembre 2026** (ispag-crm) : « Voir plus » déplie sur place une notification dont le texte est coupé. **Constats et idées**, rien n'est construit :
- Le panneau garde les couleurs de l'ancien thème (bouton « Tout marquer comme lu » bleu, onglet actif souligné en vert) : à accorder au nouveau thème.
- Sur iPad et iPhone, les boutons ouvrir / lu / corbeille d'une notification courte n'apparaissent qu'après un toucher (ils sont prévus pour le survol à la souris).

## Prix revendeur : suites possibles

**Fait le 25 décembre 2026** (ispag-tank-builder, `ISPAG_Tank_Pricing::purchase_attempts()`) : si le fournisseur de l'article n'a pas de prix pour le réservoir, le calcul du revendeur prend TML. Réservoir créé hors ISPAG : fournisseur enregistré d'office (`ISPAG_Tank_Rules::supplier_to_save()` : revendeur TML ; autres comptes acier Diem, inox TML) ; un administrateur voit la raison d'un prix absent avec `?ispag_diag=reseller` sur la page projet. **Idées**, rien n'est construit :
- Indiquer dans la pastille « prix revendeur à valider » avec le tarif de quel fournisseur le prix a été calculé, quand ce n'est pas celui de l'article.
- Prévenir ISPAG quand un revendeur n'obtient aucun prix : aujourd'hui, le message lui annonce qu'ISPAG enverra un prix, mais personne n'est averti.
- La fenêtre d'ISPAG calcule avec les valeurs affichées, le revendeur avec les valeurs enregistrées : signaler quand le fournisseur affiché n'est pas celui enregistré.
- Réservoir au prix revendeur inscrit, puis modifié par ISPAG : le prix ne bouge pas (prix manuel). Proposer à ISPAG de le recalculer.
- Prix de vente fixé par ISPAG et gardé après une modification du revendeur : montrer à ISPAG, à côté de la pastille, le prix que donnerait le calcul.
- Duplication d'un projet par ISPAG : la pastille « validé » est copiée avec le prix. À décider : la remettre « à valider » ?

**Fait le 25 décembre 2026** (ispag-project-manager) : le prix revendeur s'inscrit tout seul dans l'article à chaque enregistrement, sans bouton ; toute modification du revendeur retire la validation.

## Date d'un projet issu d'une offre : suites possibles

**Fait le 25 décembre 2026** (`ISPAG_Detail_Page::convert_to_project()`) : la transformation met la date de création et la date de commande à aujourd'hui ; la date de l'offre est gardée dans `achats_project_meta` (`ispag_offer_created_at`). **Idées**, rien n'est construit :
- Afficher « Offre du … » sous la date de création sur la page projet, pour voir le délai entre l'offre et la commande.
- Projets déjà transformés : leur date de création est encore celle de l'offre. La remettre à la date de commande (`TimestampDateCommande`) demanderait une correction en base, à décider.
