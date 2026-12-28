# V2 — Facturation par école

**EN:** [v2-billing-per-school.md](../en/v2-billing-per-school.md)

## Changement majeur

La **préparation** d’un client est sur la fiche école (`school/show?panel=billing`). Le menu **Facturer** est la liste du mois devant cette fiche (`/facturer`). L’ancien onglet Agenda (`/billing`) n’est plus l’entrée.

### Avant (v1)

- Onglets Agenda : Planning · Calendrier · **Préparation facturation** · Par date
- Vue globale toutes écoles confondues

### Après (v2)

- Le menu **Facturer** ouvre la liste du mois des clients qui ont encore des séances non facturées (`/facturer`).
- La préparation d’un client reste sur `school/show?panel=billing`.
- Les anciennes URL `/billing*` redirigent toujours vers l’école en session.

## Liste du mois (`/facturer`)

`BillingNavController` (`billing.prepare`). Aucune école n’est requise en session (`BillingNavTest`).

| Route | Nom | Effet |
|-------|-----|--------|
| `GET /facturer` | `billing.prepare` | Mois déjà dans la session agenda |
| `GET /facturer/previous` | `billing.prepare.previous` | −1 mois |
| `GET /facturer/next` | `billing.prepare.next` | +1 mois |
| `GET /nav/billing` | `nav.billing` | Redirection vers `billing.prepare` |

La liste elle-même, ainsi que précédent et suivant, écrivent les clés de session de l’agenda : `current_year`, `current_month` et `billing_year`, toutes tirées de ce mois calendaire. Changer de mois dans Facturer déplace donc la période de l’agenda et le filtre d’année de la liste des écoles.

Les lignes viennent de `Planning::getDetails` pour ce mois, regroupées par `PlanningBillingSummary::fromPlanning`. Le HT est `Tools::planningGain`. Le TTC est `round(HT × 1,2, 2)` par école (la classe écrit le littéral `1.2`, la même valeur que `Tools::VAT_MULTIPLIER`).

Les trois chiffres sous la période couvrent **toutes** les écoles qui ont une séance ce mois-là, y compris celles déjà entièrement facturées :

| Chiffre | Formule |
|---------|---------|
| Déjà facturé | `round(monthTotal − monthRemaining, 2)` |
| Reste à facturer | somme de `unbilled_amount_ttc` |
| Total | somme de `amount_ttc` |

Les cartes utilisent `.resource-grid` / `.billing-prepare-card` (la même grille que les écoles et les groupes). Une carte n’apparaît que si `unbilled_sessions > 0`. Tri : nombre de séances non facturées, puis HT non facturé, puis heures (`courses.session_length` sur la ligne de planning — tri seulement, pas affiché). Le montant déjà facturé d’une carte est `amount_ttc − unbilled_amount_ttc`. **Préparer** ouvre `school.show` avec `panel=billing`.

Une liste de cartes vide affiche quand même les totaux de la période et `messages.billing_prepare_empty`.

Le titre de période passe par `TerminologyLocale::normalizeBaseLocale` et Carbon `translatedFormat('F')`, puis l’année.

## Écran fiche école

Composant : `resources/views/components/school-billing-section.blade.php`

| Bloc | Description |
|------|-------------|
| Sélecteur de période | Mois précédent / suivant, liste déroulante des mois |
| Bascule **Par date** | Regroupement chronologique vs par cours (session `school_billing_by_date`) |
| Tableaux sessions | Groupe, horaire, heures, **HT**, **TTC**, n° facture |
| Totaux | Heures et montants HT / TTC par cours et par école |
| Actions (mode Edit) | **Facturer** un cours, ou assigner / **Facturer tout le mois** si le mois est entièrement non facturé |

### Montants par ligne de session

Chaque intervention affiche HT et TTC à côté des heures (`Tools::getBillingInformation()`) :

| Colonne | Source |
|---------|--------|
| Heures | `sessionDurationHours()` — badge d’alerte si la durée ≠ `session_length` du cours |
| HT | `planningGain()` stocké dans `gain` |
| TTC | `gain_ttc` = `round(gain * Tools::VAT_MULTIPLIER, 2)` (multiplicateur TVA **1,2**) |
| N° facture | `planning.invoice_id` |

Les **totaux** cours / école affichent `gain` HT et `gain * 1.2` TTC en ligne — ils ne somment pas les `gain_ttc` arrondis par ligne.

La directive `@money` ajoute déjà `€` (`AppServiceProvider`). Les cellules de ligne utilisent `@money($schedule['gain'])` / `@money($schedule['gain_ttc'])` **sans second symbole euro**. Les totaux utilisent `number_format(...) € HT / ... € TTC`.

Mise en page (`resources/css/bills.css`) : `table-layout: fixed` ; groupe 30 % avec ellipse ; horaire 25ch ; heures 10ch ; montants 15ch ; facture 10ch.

## Variables de session billing

| Clé | Rôle |
|-----|------|
| `billing_year` | Année **calendaire** de la période facturation (distincte de `current_year` académique) |
| `current_month` | Mois affiché |
| `school_billing_by_date` | Vue par date activée ou non |

Initialisation : `billing_year` = année courante si absent (`Tools::getBillingYear`).

## Routes

| Route | Action |
|-------|--------|
| `school/{school}/billing/previous` | Mois précédent |
| `school/{school}/billing/next` | Mois suivant |
| `school/{school}/billing/by-date` | Bascule vue par date |
| `school/{school}/billing/jump-unbilled` | Sauter au dernier mois antérieur avec sessions non facturées |
| `school/{school}/billing/set-bill` | Rattacher une facture aux sessions du mois |

Legacy : `/billing*` redirige vers `school.show?panel=billing` si une école est en session (`BillingController::redirectToSchoolBilling`). Sans école en session, la redirection va vers la liste des écoles.

## Bande de synthèse

`school-summary-band` est affichée sur chaque panneau de la fiche, au-dessus du contenu d’onglet (`SchoolController::schoolSummary`).

| Chiffre | Règle |
|---------|-------|
| Non facturé | Sessions avec `begin <= now` et `invoice_id` vide. Le HT est la somme de `planningGain`. Le TTC est `amountTtcFromHt` de cette somme (une conversion, pas une somme de TTC de ligne déjà arrondis). Lien : `?panel=billing` |
| À encaisser | Toutes les factures impayées de cette école, quelle que soit l’année d’émission (`paid_at` null). HT et TTC passent par `amountHt()` / `amountTtc()` (prime incluse). Lien : liste des factures avec `school_id` et `payment=unpaid`. Ce n’est pas la carte « à encaisser » de la Synthèse, qui ne garde que les factures émises cette année |
| Prochaine session | Premier planning avec `begin > now`, ou un tiret |

## Calcul des montants

Centralisé dans `App\Http\Utility\Tools` :

- `sessionDurationHours()` — durée réelle de la session
- `billableMultiplier()` — normalise le taux facturable (correction import calendrier)
- `planningGain()` — montant HT session (`gain`)
- `gain_ttc` — `round(gain * VAT_MULTIPLIER, 2)` pour la colonne TTC

Utilisé par la préparation facturation **et** les stats « non facturé » de la liste écoles.

Le bandeau **gain mensuel** / **taux horaire** sous les totaux école réutilise le même `monthlyGain` HT, sans libellé TVA — à ne pas confondre avec le budget TTC de la barre de période de l’agenda.

## Lien avec la Trésorerie

Les factures créées depuis la section facturation d'une école sont listées dans **Trésorerie**. Quand une ligne bancaire créditrice est rapprochée d'une facture, le rapprochement bancaire renseigne `Invoice::paid_at` avec la date de l'opération bancaire si le champ était encore vide.

### Périmètre : un cours ou tout le mois

Mode Edit uniquement. L’en-tête de chaque cours est une seule ligne : nom du cours, date de facture et action (`bills.css` `.billing-course-header`, `flex-wrap: nowrap`).

| Situation | Ce que l’écran propose |
|-----------|------------------------|
| Le cours a au moins une session avec `planning.invoice_id` vide | Date + **Facturer** (`invoice_create_this_course`). GET `invoice.create` avec `from_school_billing=1`, `school_id`, `course_id`, `month`, `year`, `cmd=detailed`. |
| Toutes les sessions de ce cours ont déjà une facture | **Facture déjà assignée**. Cet écran n’ouvre pas une seconde facture pour ce cours. |
| Toutes les sessions du mois sont non facturées | Pied de page : assigner une facture existante (`school.billing.setBill`, sans `course_id`) et **Facturer tout le mois** (même URL de création, sans `course_id`). |
| Mois mixte | Les actions du pied de page restent masquées. Les cours non facturés affichent toujours **Facturer**. |

`invoices.course_id` (FK nullable vers `courses`, `nullOnDelete`, migration `2026_10_19_100000_add_comment_and_course_id_to_invoices_table`) mémorise le périmètre. Une facture de mois entier le laisse à `null`. `Invoice::course()`.

`InvoiceController::resolveCourseForSchool` : `course_id` vide = le mois ; un cours qui n’appartient pas à cette école → **403**. L’école doit être dans `User::getSchools()`, sinon create et store renvoient aussi **403**. Les lecteurs sont en **403** ; admins et éditeurs peuvent créer.

Les lignes d’aperçu viennent de `Tools::getInvoiceDetails(..., $courseId)`. `Planning::getPlanningBySchoolAndDate` filtre `plannings.course_id` seulement si un cours est fourni. À l’enregistrement, `InvoiceService::linkPlanningToInvoice` écrit `préfixe facture + id` sur **toutes** les sessions de la fenêtre, y compris celles qui avaient déjà un numéro. L’écran école masque **Facturer tout le mois** dès qu’une session est facturée : un mois mixte ne peut pas être réécrit d’un coup. **Facturer** sur un cours seulement en partie facturé réécrit quand même toutes les sessions de ce cours pour le mois. Une création Trésorerie qui poste un `course_id` fait de même. `BillingController::setBill` écrase de la même façon ; le formulaire d’assignation n’apparaît que si le mois est entièrement non facturé et n’envoie pas `course_id`.

Depuis la facturation école, le périmètre est un `course_id` caché. L’indication affiche le nom du cours ou **Tout le mois**. La description est préremplie avec le nom du cours. `from_school_billing` renvoie vers `school.show` avec le fragment `#billing`. Ce fragment ne sélectionne pas l’onglet. L’onglet est `?panel=billing` (ou `?focus=billing`). L’ancre `#billing` n’existe que si le panneau facturation est déjà celui qui est rendu.

Hors facturation école, le formulaire de création affiche un select **Périmètre** (`invoice_scope`) : vide = tout le mois, sinon chaque cours de l’école (`$school->courses()`, ordre du nom, **y compris les cours archivés** — pas `SchoolCourseOptions`). Le select ne recharge pas l’aperçu. L’aperçu suit le `course_id` du GET ; `store` rattache le `course_id` posté. Pour changer les lignes, rouvrir la création avec la query voulue.

### Montants de facture

La TVA des factures est fixe : `Tools::VAT_MULTIPLIER` vaut **1,2** (`Tools::vatRateLabel()` → `20%`). Ce n’est pas le pourcentage `tax_amount` des dépenses.

`invoices.amount` est le **TTC des sessions / du forfait** à la création et à l’édition : `Tools::amountTtcFromHt($ht)` = `round(HT × 1,2, 2)`. Une prime hors cours optionnelle est stockée à part dans `invoices.bonus_amount` (TTC aussi). Les totaux utilisés par le pied du PDF, la liste des factures, le rapprochement bancaire et les KPI de Synthèse sont `Invoice::amountHt()` / `amountTtc()`, qui ajoutent cette prime.

`InvoiceController::store` choisit d’abord le HT, puis convertit. Il appelle toujours `Tools::getInvoiceDetails` pour l’école, le mois, l’année et le cours postés (cours vide = mois entier), même si l’écran de création affichait un aperçu vide.

| Situation | HT retenu (stocké en TTC) | Lignes PDF |
|-----------|---------------------------|------------|
| Des sessions existent dans cette fenêtre | `round(HT planning, 2)`. Les champs postés `amount_ht`, `amount_ttc` et l’ancien `amount` sont ignorés. | Lignes de planning. **P.U. HT** = tarif horaire, quantité = heures. |
| Aucune session (facture à la demande, hors agenda) | `Tools::invoiceHtFromForm`. Un `amount_ht` **positif** l’emporte. Sinon un `amount_ttc` positif, puis un ancien `amount` positif, est un TTC converti en `round(TTC / 1,2, 2)`. | Une ligne de type `T` via `InvoiceService::buildOnDemandLines` : `[description, "20%", HT, 1, 1, "T"]`. **P.U. HT** et le total de ligne sont ce HT, quantité **1,00**. |

`course_id` est toujours enregistré s’il a été posté.

Un HT à **0**, un formulaire vide ou un résultat négatif est refusé (erreur `amount_ht`, `invoice_amount_must_be_positive`). Aucune facture n’est créée. `invoiceHtFromForm(0, 120)` vaut quand même 100 : un HT non positif laisse passer un TTC positif.

### La création est atomique

`store` exécute l’insertion, l’écriture du PDF et `linkPlanningToInvoice` dans une seule `DB::transaction`. Le fichier `invoices/{préfixe}{id}.pdf` n’est pas couvert par cette transaction. Le drapeau `pdfWritten` est posé juste avant `InvoiceService::saveToDisk`, pour inclure une écriture partielle. Si une exception survient après ce drapeau, et que le fichier n’existait pas déjà, le `catch` le supprime. Un fichier déjà présent (un orphelin d’un échec plus ancien, par exemple) est laissé en place. L’insertion est annulée avec la transaction : un échec ne laisse pas une facture numérotée sans PDF et ne consomme pas le numéro. L’utilisateur voit `invoice_save_error` et reste sur le formulaire. Un id déjà pris échoue de la même façon : le PDF qui appartient déjà à ce numéro n’est pas supprimé.

Le pied (`InvoiceGenerator::drawInvoiceDetailsTable`) ne somme pas les lignes. **Total HT** = `Invoice::amountHt()`, **Total TVA 20%** = `amountTtc() − amountHt()`, **Total TTC** = `amountTtc()`. Ces deux méthodes ajoutent la prime hors cours quand `bonus_amount` est positif. `amountStoredAsHt()` compare seulement `invoices.amount` (prime exclue) au HT planning lié à 0,02 près. Une facture à la demande actuelle (pas de total planning correspondant) est donc relue en TTC.

Formulaire de création (`resources/views/invoice/create.blade.php`) : champs texte `amount_ht` et `amount_ttc`. Alpine convertit en direct (`× 1,2` / `÷ 1,2`, deux décimales). Indication : `invoice_amount_vat_hint`. `mergeInvoiceDecimalFields` retire les espaces et les espaces insécables, et change les virgules en points avant validation. Quand le GET a chargé des lignes de planning (`cmd=detailed` et des sessions existent), les deux champs sont **en lecture seule** et préremplis avec ce HT. Le total d’aperçu est HT × 1,2, plus le TTC de la prime si un montant de prime est saisi.

**Facturer** / **Facturer tout le mois** depuis l’école passent `cmd=detailed` : l’aperçu correspond à ce que `store` tarifiera. **Créer une facture** depuis les factures (`invoice.create?school_id=`) ne passe pas `cmd`. L’aperçu peut être vide et les champs saisissables alors que des sessions existent pour le mois posté. `store` ignore alors les montants saisis et tarifie le planning. Changer le mois, l’année ou le périmètre change la fenêtre de recherche avec les valeurs postées ; le select de périmètre ne recharge toujours pas l’aperçu. Ce même aperçu vide masque aussi les champs de prime (voir [Prime hors cours](#prime-hors-cours)).

Édition (`invoice/edit`) : un champ nommé `amount`, libellé **Montant HT**, valeur `sessionAmountHt()` (sessions seulement, prime exclue). La mise à jour traite ce champ comme du HT (à la création, l’ancien champ `amount` est du TTC). Elle stocke le TTC dans `invoices.amount` et régénère le PDF avec `resolveLines` : planning lié, puis `getInvoiceDetails`, puis une ligne à la demande à partir de la description et du nouveau HT. Modifier le HT d’une facture d’agenda change le pied et laisse les prix unitaires des lignes sur les tarifs du planning. Modifier et supprimer n’est possible que pour la dernière facture impayée de la série de l’entreprise — voir [Verrou de série](#verrou-de-série).

Tests : `tests/Feature/OnDemandInvoiceAmountTest.php`, `tests/Unit/InvoiceAmountConversionTest.php`, `tests/Feature/InvoiceBonusLineTest.php`, `tests/Feature/InvoiceSeriesLockTest.php`.

### Prime hors cours

Ligne tarifée optionnelle sur la **même** facture que les sessions. Libellé UI : **Prime hors cours** (`invoice_bonus`). Désignation par défaut : **Prime**.

| Règle | Détail |
|-------|--------|
| Quand le formulaire l’affiche | Création : le GET a chargé des lignes de planning (`count($items) > 0`, donc `cmd=detailed` et des sessions existent). Édition : `Invoice::hasLinkedSessions()` (`planning.invoice_id` = préfixe + id). |
| Factures à la demande | Le formulaire de création masque les champs. `store` ignore les champs de prime postés quand `getInvoiceDetails` ne renvoie aucune ligne. |
| Stockage | `bonus_label` (max 255) et `bonus_amount` (TTC). Un montant vide ou 0 stocke les deux à `null`. Un libellé vide devient **Prime**. |
| Montant | Même paire HT/TTC que les sessions. `Tools::invoiceOptionalHtFromForm` : un HT positif l’emporte ; sinon un TTC positif est converti. Un négatif est refusé (`bonus_amount_ht`, `invoice_bonus_must_not_be_negative`). |
| PDF | Ligne supplémentaire de type `T` après les sessions : `[libellé, "20%", HT, 1, 1, "T"]`. Quantité **1,00**. Le commentaire reste sous le premier titre de cours, pas sous la prime. |
| Liste | Sous la description : libellé · TTC de la prime. Les colonnes HT et TTC sont les totaux généraux. |
| Liste d’accueil | `User::getSchoolsAndBudget` somme `invoices.amount + COALESCE(bonus_amount, 0)`. Elle n’appelle **pas** `amountTtc()` : un ancien `amount` HT est donc ajouté tel quel, puis le TTC de la prime. |

La création depuis les factures sans `cmd=detailed` masque les champs de prime même si des sessions existent. `store` tarifie quand même le planning et **enregistre** une prime si ces champs sont postés. Rouvrir la création depuis la facturation école (`cmd=detailed`) pour voir les champs.

À l’édition, vider le montant de prime stocke `null`. Si la facture n’a plus de sessions liées, les champs sont masqués et `update` efface `bonus_label` / `bonus_amount`.

### Verrou de série

`Invoice::canAlterDocument()` n’est vrai que si `paid_at` est vide **et** que l’id égale `Invoice::latestIdForCompany` (plus grand `invoices.id` de ce `company_id`, même ordre que `InvoiceService::calculateNextInvoiceId`). Le verrou est par entreprise, pas par école.

| Situation | Modifier / supprimer | Flash / infobulle |
|-----------|----------------------|-------------------|
| Dernière facture, impayée | Autorisé | — |
| Dernière facture, payée | Refusé | `invoice_paid_locked` |
| Facture plus ancienne, payée ou non | Refusé | `invoice_series_locked` (« Seule la dernière facture de la série… ») |

`edit`, `update` et `destroy` redirigent vers la liste avec ce flash d’erreur. La liste grise les icônes modifier et supprimer et garde l’infobulle. Le bascule payé et l’émission e-facture ne font pas partie de ce verrou. Le bascule est seulement `POST /invoice/payed/{invoice_id}` (`invoice.payed`) ; un GET répond 405. L’id d’une autre entreprise répond 404. Supprimer la dernière facture libère ce numéro : la création suivante le réutilise, et la facture précédente devient la dernière.

Un lecteur reste en **403**. La facture d’une autre entreprise reste en **403**.

### Commentaire de facture

`invoices.comment` est un texte nullable, validé `nullable|string|max:2000`. Une valeur vide est stockée `null`.

| Surface | Comportement |
|---------|--------------|
| Création et édition | Textarea. Aide : affiché sur l’écran de la facture et sur le PDF. L’édition ne change pas `course_id`. Seule la dernière facture impayée de la série de l’entreprise est éditable. La mise à jour régénère le PDF. |
| Liste Trésorerie | Sous la description (`.invoice-table__comment`, `white-space: pre-wrap`). |
| PDF | Une fois, dans la colonne **Désignation**, juste sous la première ligne de type `T` (titre de cours). `InvoiceGenerator::drawDesignationComment` : Helvetica Bold **12 pt** (`setTitleFont`), `MultiCell` largeur **108**. Une facture multi-cours ne le répète pas sous les titres suivants. Sans ligne `T`, il est dessiné une fois après la dernière ligne. Il n’est pas sous les conditions de règlement. |
| CII | `IncludedNote` supplémentaire, code sujet **`AAI`**, après les mentions `PMT`, `PMD`, `AAB`. Un commentaire réduit à des espaces est omis. Ce n’est pas une ligne tarifée. |

### Récupération du document

Si le PDF disparaît ensuite, l’ouverture de la facture le régénère avec `InvoiceService::ensurePdfOnDisk()`. Le service utilise d’abord les lignes de planning rattachées, puis `Tools::getInvoiceDetails()` pour le mois, l’école et le `course_id` de la facture, et enfin une ligne manuelle à partir de la description et du montant HT.

## Bouton « Sauter aux sessions non facturées »

- Recherche en arrière mois par mois la dernière période avec au moins une session sans facture
- **Désactivé** s’il n’existe aucun mois antérieur non facturé
- Méthodes modèle : `School::findPreviousUnbilledPeriod()`, `hasPreviousUnbilledPeriod()`

## Fichiers clés

| Fichier | Rôle |
|---------|------|
| `app/Http/Controllers/BillingNavController.php` | Liste Facturer du mois |
| `app/Support/PlanningBillingSummary.php` | HT / TTC par école pour cette liste |
| `app/Http/Controllers/BillingController.php` | Navigation période, setBill, jump unbilled |
| `app/Http/Controllers/InvoiceController.php` | Montants HT/TTC, périmètre, prime, commentaire, téléchargement, verrou de série |
| `app/Models/Invoice.php` | `amountHt()` / `amountTtc()` avec la prime ; `canAlterDocument()` |
| `app/Http/Utility/Tools.php` | TVA 1,2, `invoiceHtFromForm`, `invoiceOptionalHtFromForm`, `getInvoiceDetails` |
| `app/Services/InvoiceService.php` | PDF, régénération, ligne de prime, rattachement planning selon le cours |
| `app/Classes/InvoiceGenerator.php` | Commentaire dans la colonne Désignation |
| `app/Http/Controllers/SchoolController.php` | Chargement données billing sur `show` |
| `app/Models/School.php` | `getBillingPlanning()`, recherche non facturé |
| `app/Models/User.php` | `getUnbilledStatsBySchool()` pour la liste |
| `resources/css/bills.css` | Styles section facturation |

## Voir aussi

- [V2 — navigation](v2-navigation-modules.md)
- [V2 — trésorerie & rapprochement bancaire](v2-tresorerie-rapprochement-bancaire.md)
- [Facturation électronique](facturation-electronique.md)
- [Modèle de données](modele-donnees-formation.md)
