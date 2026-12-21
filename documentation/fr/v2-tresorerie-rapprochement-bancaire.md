# V2 - Trésorerie et rapprochement bancaire

**EN:** [v2-treasury-bank-reconciliation.md](../en/v2-treasury-bank-reconciliation.md)

## Intention

Le module **Trésorerie** regroupe le suivi financier global :

- factures émises et payées ;
- création de facture depuis le contexte école courant ;
- banques, comptes bancaires et imports de relevés ;
- rapprochement des factures, dépenses et notes de frais ;
- notes de frais et dépenses autonomes.

Le parcours bancaire relie les opérations réelles aux enregistrements VRP sans modifier la préparation de facturation située sur chaque fiche école.

## Entrées principales

| Écran | Route | Contrôleur / vue |
|-------|-------|------------------|
| Synthèse trésorerie | `/treasury` | `TreasuryController@index`, `resources/views/treasury/index.blade.php` |
| Liste factures | `/treasury/invoices` | `TreasuryController@invoices`, `resources/views/treasury/invoices.blade.php` |
| Banques, comptes et imports | `/treasury/bank` | `BankController@index`, `resources/views/treasury/bank/index.blade.php` |
| Détail d'un relevé importé | `/treasury/bank/imports/{import}` | `BankController@show`, `resources/views/treasury/bank/show.blade.php` |
| Note de frais | `/treasury/reports/{expenseReport}` | `TreasuryController@showReport`, `resources/views/treasury/report.blade.php` |
| Dépenses | `/treasury/expenses` | `TreasuryController@expenses`, `resources/views/treasury/expenses.blade.php` |
| Catégories | `/treasury/categories` | `ExpenseCategoryController@index`, `resources/views/treasury/expense-categories.blade.php` |
| Créer / modifier une dépense | `/treasury/expenses/create`, `/treasury/expenses/{expense}/edit` | `TreasuryController`, `resources/views/treasury/expense-form.blade.php` |

Les anciennes URLs `/treasury/reconciliation*` redirigent vers les écrans banque. `GET /treasury/expenses/categories` redirige vers `/treasury/categories`.

## Dépenses et notes de frais

Les sorties sont limitées à l'entreprise (`expenses.company_id`, `expense_reports.company_id`). Il n'y a pas d'écran « créer une note » : la première dépense qui rejoint une note crée la ligne du mois. Une seule note par entreprise, année et mois (`unique` sur ces trois colonnes).

| Type | Stockage | Écran |
|------|----------|-------|
| Ligne de note | `expenses.expense_report_id` renseigné | `/treasury` `#expense-reports` |
| Dépense hors note | `expense_report_id` null | `#standalone-expenses` |

L'année de la synthèse est `current_year` en session. La valeur `all` utilise quand même l'année civile courante pour la carte de solde, la liste des notes et les dépenses hors note. `/treasury/expenses` affiche le total TTC annuel des notes de frais (hors lignes autonomes) dans l'en-tête d'année, à côté du filtre. Le catalogue des catégories est un onglet de **Factures**, pas de Dépenses — voir [Catégories de dépenses](#catégories-de-dépenses).

### Création et édition

Les boutons (créer, modifier, supprimer, valider, payer) ne s'affichent qu'en mode `Edit` (`User::getMode()`). `TreasuryController` ne vérifie **pas** ce mode. Tout utilisateur du tenant qui peut appeler la route peut écrire. Un enregistrement d'une autre entreprise renvoie **403**.

`GET /treasury/expenses/create` (bouton **Créer une dépense**) ne passe pas `standalone=1` : **Inclure dans une note de frais mensuelle** est donc coché au départ. Le décocher pour une dépense hors note ; la date de paiement n'apparaît que dans ce cas. Le bouton **Créer une dépense hors note** ouvre `?standalone=1` (case décochée). À l'édition d'une dépense hors note, la case reste décochée. Le champ **Catégorie** propose les noms **débit** du catalogue, plus les noms déjà utilisés sur des dépenses ; les catégories crédit en sont absentes. Un nouveau nom est enregistré par `ExpenseCategory::rememberForCompany` comme ligne débit (`is_credit` false), sans dossier. `?report_id=` préremplit cette note et renvoie **403** si le statut n'est pas `draft`.

| Champ | Contrainte |
|-------|------------|
| `expense_date`, `label` | Obligatoires. Libellé max 255 |
| `amount` | Numérique ≥ 0, obligatoire. C'est le montant **TTC** des totaux, du PDF et du rapprochement |
| `tax_amount` | Numérique optionnel **0–100**. C'est un **pourcentage de TVA**, pas un montant (libellé « TVA % »). Vide → **20** en base. HT = `amount / (1 + pourcentage/100)`, sauf TVA non récupérable |
| `vat_non_recoverable` | Case optionnelle. Cochée, `Expense::amountHt()` renvoie le TTC (la note traite le HT comme égal au TTC). Un taux stocké à 0 fait de même |
| `payment_date` | Hors note seulement. Forcé à `null` dès que la ligne est sur une note |
| `vendor`, `category`, `payment_method` | Optionnels, max 255. La liste fournisseur reprend les valeurs déjà saisies. `expenses.category` stocke le nom. La datalist du formulaire ne contient que les catégories **débit** du catalogue, plus les noms déjà utilisés ; les catégories crédit en sont absentes. Un nouveau nom est créé en débit (`is_credit` false), sans dossier |
| `notes` | Validé et fillable, mais le formulaire **n'a pas de champ notes** |
| Lien note | Case `include_in_expense_report` **ou** `expense_report_id` posté. Le mois vient de `expense_date` via `firstOrCreate` sur `(company_id, year, month)`, sauf un envoi non récurrent qui fournit `expense_report_id` (cet id est utilisé tel quel) |

**Récurrence** (`is_recurring`, fréquence `monthly` ou `yearly`, `recurring_until` à partir de `expense_date`) : `store` insère une ligne par période, de la date de début jusqu'à `recurring_until` inclus (`addMonthNoOverflow` / `addYearNoOverflow`). Chaque ligne résout la note de son propre mois si la case est cochée. `update` réécrit **cette ligne seulement** et ne génère pas le reste de la série.

Une ligne rattachée à une note se modifie ou se supprime tant que la note est `draft` ou `validated`. Une note `paid` renvoie **403** (`ensureExpenseIsEditable`). Les lignes hors note restent modifiables. Enregistrer une modification, ou supprimer une ligne, sur une note `validated` la repasse en `draft` et efface `submitted_at` (`reopenValidatedReport`). Si la modification rattache aussi la ligne à une autre note validée, celle-ci est rouverte. Le formulaire d'édition reposte un `expense_report_id` caché, et le serveur traite tout id renseigné comme un rattachement : décocher **Inclure dans une note de frais mensuelle** ne détache **pas** la ligne.

`store` n'exige **pas** que la note cible soit `draft`. `firstOrCreate` rattache une nouvelle ligne à une note déjà validée ou payée pour ce mois. Le parcours `?report_id=` est celui qui contrôle le brouillon.

### Statut de la note

`expense_reports.status` vaut `draft` par défaut. Valeurs utilisées : `draft`, `validated`, `paid`. Il n'existe pas de statut `submitted`. Le libellé **Soumises** de la carte de solde est le total des notes **`draft`**. `submitted_at` est une date renseignée à la validation.

| Action | Depuis | Vers | Effet |
|--------|--------|------|-------|
| Valider | `draft` | `validated` | Renseigne `submitted_at` s'il est vide |
| Annuler la validation | `validated` | `draft` | Efface `submitted_at` |
| Marquer payée | `validated` | `paid` | `payment_date` obligatoire ; renseigne `reimbursed_at` ; complète `submitted_at` si vide |
| Annuler le paiement | `paid` | `validated` | Efface `reimbursed_at` |

Valider une note payée renvoie **403**. Payer une note qui n'est ni `validated` ni `paid` renvoie **403**. Le bénéficiaire affiché à l'écran et sur le PDF est le **nom de l'utilisateur connecté**, pas un champ stocké. PDF : `GET /treasury/reports/{expenseReport}/pdf`, fichier `note-de-frais-{AAAA}-{MM}.pdf`.

### Carte de solde

`#treasury-balance` n'est pas `BankBalanceService` :

- montant d'ouverture du compte `companies.billing_bank_account_id` s'il existe (**le flag actif n'est pas testé**), sinon le `TreasuryBalance` de l'année (créé à 0 au 1er janvier s'il manque) ;
- plus `Invoice::amountTtc()` pour les factures avec `paid_at` renseigné et `bill_date` dans l'année (TTC des sessions plus une éventuelle prime hors cours ; un ancien `amount` HT est d'abord normalisé) ;
- moins les totaux brouillon, validé et payé (tous les statuts) ;
- moins tous les `amount` hors note de l'année, avec ou sans `payment_date`.

`InvoiceDashboardService` et `BankBalanceService` préfèrent toujours le compte de facturation **actif**. Ne pas lire cette carte comme ce solde bancaire.

## Catégories de dépenses

Les catégories sont limitées à l'entreprise (`expense_categories.company_id`). L'écran est un onglet de **Factures** (`treasury-module-tabs` : Factures, Synthèse, Catégories), route `GET /treasury/categories`. L'entrée **Factures** de la sidebar reste active sur cet écran.

Les boutons créer, modifier, supprimer et trier ne s'affichent qu'en mode `Edit`. Le contrôleur ne vérifie pas ce mode. Une catégorie ou un dossier d'une autre entreprise renvoie **403**.

| Nature | Stockage | Où elle est proposée |
|--------|----------|----------------------|
| Débit (défaut) | `is_credit` false | Datalist du formulaire de dépense, et lignes de relevé au débit |
| Crédit | `is_credit` true | Lignes de relevé au crédit seulement. Absente du formulaire de dépense |

Les noms sont uniques par entreprise, comparaison insensible à la casse (max 255). Les dossiers (`expense_category_folders`) sont optionnels et uniques de la même façon. Un dossier peut contenir les deux natures. Le tri déplace une catégorie parmi les voisines qui partagent son dossier **et** sa nature. Supprimer un dossier efface `folder_id` sur ses catégories et les ajoute à la liste sans dossier. Les catégories ne sont pas supprimées. Supprimer une catégorie qui a déjà des rapprochements bancaires est refusé. Le flash d'erreur est « Impossible de supprimer : cette catégorie est utilisée dans un rapprochement bancaire. » La ligne reste. Renommer met à jour `expenses.category` de l'entreprise, de l'ancien nom vers le nouveau.

La page a deux vues côté client (Alpine, non mémorisées) : **Liste** et **Annuel**.

Les montants viennent uniquement des rapprochements bancaires dont la cible est la catégorie (`ExpenseCategoryLedger`). Renseigner **Catégorie** sur une dépense ne change pas ces totaux. L'année est `current_year` en session. La valeur `all` enlève le filtre d'année : toutes les `operation_date` de relevé sont prises. Chaque mouvement est `matched_amount` (TTC), daté par cette opération, libellé par la ligne de relevé. La liste n'affiche que le TTC. Déplier une ligne montre la date, le libellé du relevé, la source **Pointage banque** et le TTC. Les rapprochements dont le nom n'est plus dans le catalogue, et un nom vide, restent dans le débit **sans dossier**.

La matrice annuelle liste les catégories débit, puis les catégories crédit, puis une ligne **Factures**. Cette ligne est toutes les factures de l'entreprise qui ont une `bill_date` dans la même année, sommées avec `Invoice::amountTtc()` par mois. Ce n'est pas une catégorie du catalogue, et elle n'est pas limitée aux factures payées. La barre d'outils reprend les trois totaux du pied de tableau :

| Ligne | Formule |
|-------|---------|
| Débit | Somme des mois des catégories débit |
| Crédit | Somme des mois des catégories crédit **plus** la ligne Factures |
| Trésorerie | Crédit − débit |

Un total de trésorerie positif est teinté positif ; un total négatif est teinté négatif. Les catégories crédit portent un badge crédit vert. Les catégories débit n'ont pas de badge de nature.

## Montants de facture et fichiers PDF

Les factures stockent le `amount` des sessions / du forfait en **TTC** dans les parcours actuels de création et d'édition. Une prime hors cours optionnelle est dans `bonus_amount` (TTC). Le formulaire de création met le **HT** sur la ligne du PDF ; règles, ligne de prime, verrou de série et piège `cmd=detailed` : [Montants de facture](v2-facturation-par-ecole.md#montants-de-facture). `Invoice::amountHt()` et `Invoice::amountTtc()` ajoutent cette prime et normalisent le rapprochement bancaire, y compris pour d'anciennes factures planning dont le montant stocké peut correspondre au total HT. Le pied du PDF utilise ces deux méthodes (Total HT, TVA 20 %, Total TTC) et ne somme pas les lignes de désignation. Le rapprochement compare le crédit à `amountTtc()`, donc une prime augmente le montant qui doit tenir dans le reste à pointer.

La liste des factures affiche le HT / TTC généraux. Modifier et supprimer restent disponibles seulement pour la dernière facture impayée de l'entreprise (`latestIdForCompany`). Les lignes plus anciennes gardent des icônes grisées.

L'action PDF (`GET /invoice/{invoice}`) résiste aux fichiers manquants : `InvoiceController@show` appelle `InvoiceService::ensurePdfOnDisk()` avant de retourner `Storage::download()`. Si le fichier attendu (`invoices/{préfixe facture entreprise}{id facture}.pdf`) est absent, le service le reconstruit depuis la base :

1. lignes de planning déjà rattachées au numéro de facture ;
2. détails de planning du mois de `bill_date`, de l'école, et du `invoices.course_id` éventuel ;
3. ligne manuelle de secours avec la description et le montant HT de la facture.

La liste des factures affiche `invoices.comment` sous la description. Périmètre, commentaire PDF dans **Désignation** et note CII : [Facturation par école](v2-facturation-par-ecole.md#périmètre--un-cours-ou-tout-le-mois).

## Parcours d'import bancaire

1. Créer une banque sur `/treasury/bank`.
2. Ajouter un compte depuis la carte **+** de cette banque. Le numéro de compte est obligatoire (max 64). Libellé, date d'ouverture, montant d'ouverture, RIB et IBAN sont optionnels.
3. Marquer éventuellement un compte comme **compte bancaire de facturation** de l'entreprise, depuis la carte du compte.
4. Importer un relevé depuis cette même carte (`.xlsx`, max 10 Mo). Un import réussi ouvre l'écran du relevé.
5. Vérifier les lignes analysées. Supprimer un import depuis le tableau d'historique sur `/treasury/bank`. L'écran du relevé n'a pas de bouton supprimer. `DELETE /treasury/bank/imports/{import}` est ce que le bouton de l'historique appelle.
6. Rapprocher chaque ligne qui n'est pas entièrement lettrée.

### Contraintes d'import

| Contrainte | Détail |
|------------|--------|
| Type fichier | `.xlsx` uniquement (`statement_file`, max 10 Mo) |
| Parser | `App\Services\BankStatement\CaBankStatementParser` |
| Colonnes attendues | Date, libellé, débit euros, crédit euros |
| Périmètre | Chaque banque, compte, import, ligne et rapprochement est filtré par `company_id` |

Le parser crée un `BankStatementImport` et une `BankStatementLine` par opération. Les crédits sont positifs ; les débits sont négatifs.

## Règles de rapprochement

`App\Services\BankStatement\BankReconciliationService` crée des lignes polymorphes `BankReconciliation`.

| Ligne bancaire | Cible | Règles |
|----------------|-------|--------|
| Crédit | Une facture | Facture de la même entreprise, sans rapprochement bancaire existant, comparée au crédit via `Invoice::amountTtc()` (sessions plus prime hors cours) |
| Crédit | Groupe de factures | Au moins deux factures, même école, total TTC à 0,02 EUR près de la ligne bancaire |
| Débit | Dépense hors note | Dépense de la même entreprise, `expense_report_id` null, sans rapprochement bancaire existant. Les lignes d’une note de frais sont omises : elles ont été payées sur le compte personnel |
| Débit | Note de frais | Les notes suggérées appartiennent à la même entreprise, sans rapprochement existant, avec statut `validated` ou `paid`. On pointe le **remboursement** de la note. L’interface n’affiche que la mention de la note de frais et son mois, jamais le détail des dépenses |
| Débit ou crédit | Catégorie de la même nature | Catalogue filtré par `is_credit` selon la ligne (`expenseCategoryCandidates`). Les titres de dossier sont des libellés d'optgroup. Le texte de l'option est le nom de la catégorie seul. `matched_amount` est le montant absolu de la ligne, pas le reste. Aucun effet sur les dépenses, les factures ou les notes. Une nature incompatible est refusée |

Les suggestions automatiques privilégient les montants à **0,02 EUR** près du **reste à pointer** et les dates dans une fenêtre de **45 jours**. Pour les crédits de facture, le montant comparé est TTC, même lorsqu'une ligne ancienne nécessite une normalisation HT/TTC. Si aucune suggestion stricte n'existe, l'écran peut afficher d'autres factures non rapprochées dont le TTC tient dans le reste : il faut donc vérifier montant, date et libellé avant validation.

Les suggestions de factures sont en plus limitées à `bill_date` du **1er décembre de l'année civile précédente** au **31 décembre de l'année civile en cours** (`now()->year`, pas l'année de session). Une ligne au crédit propose factures, groupes de factures et catégories crédit. Une ligne au débit propose dépenses hors note, notes de frais et catégories débit.

Une ligne bancaire est totalement rapprochée quand la somme des `matched_amount` est à **0,02 EUR** près du montant absolu de la ligne (`BankStatementLine::isReconciled()`). Tant que le reste est supérieur à 0,02 EUR, l'écran affiche **Pointage partiel** et le **reste à pointer**. Seuls les pointages de facture enregistrent le TTC de chaque facture et doivent tenir dans ce reste. Une dépense, une note de frais ou une catégorie enregistre le montant absolu entier de la ligne et ne contrôle pas le reste. Ne pas pointer une catégorie sur une ligne qui a déjà un pointage partiel de factures : la catégorie ajoute le montant entier de la ligne par-dessus les factures déjà liées.

Chaque ligne qui n'est pas entièrement lettrée garde sa propre liste. En mode `Edit`, dès qu'au moins une telle ligne est à l'écran, une colonne de cases et un bouton **Pointer** envoient `line_ids[]` et `match_refs[{id de ligne}]` vers `POST /treasury/bank/imports/{import}/match` (`BankController@matchMany`). Choisir une valeur coche la ligne. Les lignes sans choix sont ignorées. Chaque ligne sélectionnée est traitée seule : un succès antérieur est conservé si une ligne suivante échoue. Toutes les lignes sélectionnées rapprochées → succès groupé (une seule ligne utilise le flash habituel, y compris le texte de reste). Certaines ignorées → flash avec les comptes rapprochés et ignorés. Aucune rapprochée → flash d'erreur.

## Effets de bord

Le rapprochement ne crée pas seulement un lien :

- une facture rapprochée reçoit `Invoice::paid_at` à la date de l'opération bancaire si le champ était vide ;
- une dépense autonome reçoit `Expense::payment_date` à la date de l'opération bancaire si le champ était vide ;
- une note de frais rapprochée passe en `status = paid`, reçoit `reimbursed_at` à la date bancaire et complète `submitted_at` si nécessaire ;
- une catégorie rapprochée n'écrit que la ligne `BankReconciliation`.

Le dérapprochement supprime les lignes de rapprochement de la ligne bancaire. Il ne remet **pas** automatiquement à zéro `paid_at`, `payment_date` ni le statut de note de frais.

## Soldes et KPIs de trésorerie

`InvoiceDashboardService` construit les KPIs mensuels de l'écran synthèse (`/treasury`). `current_year` = `all` utilise l'année civile courante.

Cartes de la première ligne : émises, encaissées, **factures à encaisser**, planifié. Les montants passent par `Invoice::amountTtc()` et `amountHt()` (prime incluse).

| KPI | Règle |
|-----|-------|
| Émises | `bill_date` dans l'année |
| Encaissées | `paid_at` dans l'année (une facture émise l'an dernier et payée cette année compte ici, pas dans les émises) |
| À encaisser | Émises **cette année** et `paid_at` encore vide. Indication : « Émises cette année, non encore payées ». Ce n'est **pas** émises moins encaissées : les impayées de l'an dernier sont omises, et les factures de l'an dernier payées cette année gonflent les encaissements sans réduire les émises |
| Planifié | HT planning non facturé, projeté en TTC (`× 1,2`) pour le graphique |

Le tableau mensuel liste émises, encaissées, heures, taux horaire réel, planifié et solde bancaire. Il ne reprend pas la colonne « à encaisser ».

La formule de la carte de solde (notes `draft` libellées **Soumises**, compte de facturation utilisé même s'il est inactif, factures payées via `amountTtc()`) est dans [Dépenses et notes de frais](#carte-de-solde).

`BankBalanceService` utilise le compte bancaire de facturation actif quand il est configuré. Sinon, il revient au solde d'ouverture annuel `TreasuryBalance` et aux lignes bancaires dédupliquées de l'entreprise.

La déduplication des lignes de relevé utilise le compte, la date d'opération, le libellé, le débit et le crédit. L'index de ligne n'entre pas dans la clé de déduplication du solde.

## Checklist opérationnelle

- Renseigner la date et le montant d'ouverture du compte avant de s'appuyer sur les KPIs de solde.
- Sélectionner le compte bancaire de facturation lorsqu'un seul compte doit alimenter les soldes du tableau de bord factures.
- Utiliser le rapprochement multi-factures quand un client paie plusieurs factures à la fois. Si toutes les factures ne sont pas encore identifiées, pointer celles qui collent et laisser le reste à pointer.
- Traiter le dérapprochement comme une suppression de lien : corriger manuellement les champs de paiement si un mauvais rapprochement avait marqué un enregistrement comme payé.
- Décocher **Inclure dans une note de frais mensuelle** pour une charge hors note. Le bouton **Créer une dépense** part avec la case cochée.
- Lire `tax_amount` comme un pourcentage de TVA (défaut 20) et `amount` comme le TTC.
- Cocher **TVA non récupérable** quand la taxe ne peut pas être déduite. La note imprime alors un HT égal au TTC.
- Pointer une ligne de relevé vers une catégorie quand ce n'est ni une facture, ni une dépense hors note, ni un remboursement de note. Les lignes au débit ne proposent que des catégories débit ; les lignes au crédit, que des catégories crédit.
- Lire les totaux de catégories depuis les rapprochements bancaires. Renseigner **Catégorie** sur une dépense ne déplace pas ces totaux.

## Dépannage

| Symptôme | Vérification |
|----------|--------------|
| Import refusé | Le fichier est `.xlsx`, contient les colonnes Date / libellé / débit / crédit et des lignes d'opération |
| Import bancaire invisible | L'import et le compte sélectionné appartiennent à l'entreprise de l'utilisateur connecté |
| Ligne encore non rapprochée | La somme rapprochée diffère du montant absolu de plus de 0,02 EUR. Un **reste à pointer** signifie un pointage partiel : continuer avec les factures manquantes. |
| Facture absente des suggestions | Elle peut déjà avoir un rapprochement bancaire, appartenir à une autre entreprise, un autre client que les factures déjà pointées, ou dépasser le reste à pointer. Le rapprochement utilise `amountTtc()`, qui inclut une prime hors cours |
| Modifier ou supprimer grisé sur une facture impayée | Seul le dernier id de la série de l'entreprise peut être modifié. Les impayées plus anciennes affichent `invoice_series_locked` |
| « À encaisser » différent de émises moins encaissées | La carte compte les factures **émises cette année** encore impayées. Les encaissements incluent les paiements d'années antérieures |
| Note de frais absente des suggestions | Les suggestions incluent seulement les notes `validated` ou `paid`, non rapprochées |
| Les dépenses d’une note apparaissent au pointage | Elles ne doivent pas. Le débit propose les dépenses hors note (`expense_report_id` null) et le remboursement de la note (mention + mois), pas les lignes payées sur le compte personnel |
| Nouvelle dépense sur une note déjà validée | `store` fait un `firstOrCreate` du mois et n'exige pas `draft`. La ligne reste modifiable tant que la note n'est pas `paid`. Enregistrer cette modification rouvre la note en `draft` |
| Modifier ou supprimer une note validée renvoie 403 | Ce blocage ne vaut que pour une note `paid`. Les notes `draft` et `validated` restent modifiables. Un enregistrement ou une suppression sur une note validée la rouvre en `draft` et efface `submitted_at` |
| Décocher « inclure dans une note » laisse la ligne sur la note | L'édition reposte un `expense_report_id` caché ; un id renseigné rattache encore la ligne |
| Le total d'une catégorie reste à zéro après avoir catégorisé une dépense | Les totaux comptent les rapprochements bancaires vers cette catégorie (`ExpenseCategoryLedger`), pas `expenses.category` |
| Une catégorie crédit manque sur une ligne au débit, ou l'inverse | La liste ne garde que les catégories dont `is_credit` correspond à la ligne |
| Supprimer une catégorie affiche une erreur et la ligne reste | La catégorie a déjà des rapprochements bancaires |
| Pas de bouton supprimer sur l'écran du relevé | Supprimer l'import depuis le tableau d'historique sur `/treasury/bank` |
| Le total **Soumises** semble un quatrième statut | Cette ligne est `status = draft` |

## Fichiers clés

| Fichier | Rôle |
|---------|------|
| `routes/web.php` | Routes trésorerie, import bancaire, match/unmatch et redirections legacy |
| `app/Http/Controllers/BankController.php` | CRUD banque/compte, import de relevé, filtrage, rapprochement unitaire et groupé, dérapprochement |
| `app/Http/Controllers/ExpenseCategoryController.php` | CRUD catégories et dossiers, totaux de liste, matrice annuelle |
| `app/Services/ExpenseCategoryLedger.php` | Mouvements issus des rapprochements ; factures repliées dans le total crédit ; trésorerie = crédit − débit |
| `app/Models/ExpenseCategory.php` | Nature débit/crédit, regroupement par dossier pour la liste de rapprochement |
| `app/Services/BankStatement/CaBankStatementParser.php` | Analyse des relevés XLSX |
| `app/Services/BankStatement/BankReconciliationService.php` | Suggestions, règles de rapprochement, effets de bord |
| `app/Services/InvoiceService.php` | Chemin PDF facture, régénération et reconstruction des lignes planning/manuelles |
| `app/Services/BankBalanceService.php` | Résolution des soldes et déduplication des lignes |
| `app/Services/InvoiceDashboardService.php` | Données mensuelles factures, à encaisser, planifié et banque |
| `app/Models/Invoice.php` | Totaux généraux avec prime ; verrou du dernier id de série |
| `app/Http/Controllers/TreasuryController.php` | Synthèse, dépenses, statut des notes, PDF de note |
| `app/Models/Expense.php`, `app/Models/ExpenseReport.php` | Lignes hors note et notes mensuelles |
| `app/Models/BankReconciliation.php` | Lien polymorphe vers factures, dépenses, notes de frais et catégories |
| `resources/views/components/treasury-module-tabs.blade.php` | Onglets du module trésorerie |

## Voir aussi

- [V2 - navigation et modules](v2-navigation-modules.md)
- [V2 - facturation par école](v2-facturation-par-ecole.md)
- [Facturation électronique](facturation-electronique.md)
