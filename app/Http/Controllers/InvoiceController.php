<?php

namespace App\Http\Controllers;

use App\Enums\ElectronicInvoiceStatus;
use App\Exceptions\ElectronicInvoiceException;
use App\Http\Utility\Tools;
use App\Models\Course;
use App\Models\Invoice;
use App\Models\Planning;
use App\Models\School;
use App\Services\ElectronicInvoicing\ElectronicInvoiceMonitor;
use App\Services\ElectronicInvoicing\ElectronicInvoiceService;
use App\Services\InvoiceService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class InvoiceController extends Controller
{
    private $billingService;

    private $invoiceService;

    public function __construct(InvoiceService $invoiceService)
    {
        $this->invoiceService = $invoiceService;
    }

    /**
     * Clear school context and return to the invoice list.
     */
    public function schools()
    {
        session()->forget('course');
        session()->forget('course_id');
        session()->forget('school');
        session()->forget('school_id');

        return redirect()->route('treasury.invoices.index');
    }

    public function selectSchool(Request $request)
    {
        $validated = $request->validate([
            'school_id' => 'required|exists:schools,id',
        ]);

        $school = Auth::user()->getSchools()->firstWhere('id', (int) $validated['school_id']);

        if (! $school) {
            abort(403);
        }

        session()->put('school', $school->name);
        session()->put('school_id', $school->id);
        session()->put('last_school_id', $school->id);
        session()->forget('course');
        session()->forget('course_id');

        $redirect = $request->input('redirect');

        if (is_string($redirect) && $redirect !== '' && str_starts_with($redirect, url('/'))) {
            $path = parse_url($redirect, PHP_URL_PATH) ?? '';
            $query = parse_url($redirect, PHP_URL_QUERY);

            if (preg_match('#/school/\d+/edit/?$#', $path)) {
                $url = route('school.edit', $school->id);

                return redirect()->to($query ? "{$url}?{$query}" : $url);
            }

            if (preg_match('#/school/\d+/?$#', $path)) {
                $url = route('school.show', $school);

                return redirect()->to($query ? "{$url}?{$query}" : $url);
            }

            return redirect()->to($redirect);
        }

        return redirect()->route('treasury.invoices.index');
    }

    /**
     * @deprecated Redirects to treasury invoices list.
     */
    public function index()
    {
        return redirect()->route('treasury.invoices.index', request()->query());
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request)
    {
        $this->authorizeInvoiceEditor();

        $school_id = $request->school_id ?? session('school_id');

        if (! $school_id) {
            session()->flash('warning', __('messages.invoice_create_requires_school'));

            return redirect()->route('treasury.invoices.index');
        }

        $school = Auth::user()->getSchools()->firstWhere('id', (int) $school_id);

        if (! $school) {
            abort(403);
        }

        $selectedCourse = $this->resolveCourseForSchool($request->course_id, $school);
        $courseId = $selectedCourse?->id;
        $courses = $school->courses()->orderBy('name')->get();
        $bill_date = date('d/m/Y', strtotime($request->bill_date ?? 'now'));
        $month = $request->month ?? date('m');
        $year = $request->year ?? date('Y');
        $cmd = $request->cmd;

        $user = Auth::user();
        $bill_number = $this->invoiceService->calculateNextInvoiceId($user);
        $invoice_id = $user->company->bill_prefix.$bill_number;

        $company = $user->company->load('billingBankAccount.bank');

        if ($cmd == 'detailed') {
            [$items, $total_amount] = Tools::getInvoiceDetails($school->id, $month, $year, $invoice_id, false, $courseId);
        } else {
            $items = [];
            $total_amount = 0;
        }

        $fromSchoolBilling = $request->boolean('from_school_billing');

        return view('invoice.create', compact(
            'invoice_id',
            'bill_number',
            'company',
            'school',
            'courses',
            'courseId',
            'selectedCourse',
            'items',
            'month',
            'year',
            'bill_date',
            'total_amount',
            'fromSchoolBilling'
        ));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $this->authorizeInvoiceEditor();

        $this->mergeInvoiceDecimalFields($request);

        $validated = $request->validate([
            'invoice_id' => 'required',
            'description' => 'required',
            'comment' => 'nullable|string|max:2000',
            'bonus_label' => 'nullable|string|max:255',
            'bonus_amount' => 'nullable|numeric',
            'bonus_amount_ht' => 'nullable|numeric',
            'bonus_amount_ttc' => 'nullable|numeric',
            'amount' => 'nullable|numeric',
            'amount_ht' => 'nullable|numeric',
            'amount_ttc' => 'nullable|numeric',
            'month' => 'required|numeric',
            'year' => 'required|numeric',
            'bill_date' => 'required|date_format:d/m/Y',
            'school_id' => 'required|exists:schools,id',
            'course_id' => 'nullable|exists:courses,id',
        ]);

        $month = $request->month;
        $year = $request->year;
        $bill_date = $request->bill_date;

        $company = Auth::user()->company;
        $invoice_id = $request->invoice_id;                           // This is the numeric part only
        $invoice_name = $company->bill_prefix.$invoice_id;     // This is the full ID with the company prefix
        $school = Auth::user()->getSchools()->firstWhere('id', (int) $request->school_id);

        if (! $school) {
            abort(403);
        }

        $selectedCourse = $this->resolveCourseForSchool($request->course_id, $school);
        $courseId = $selectedCourse?->id;

        // 1. Always fetch planning details first to see if this constitutes a valid agenda invoice
        [$items, $calculatedHt] = Tools::getInvoiceDetails($school->id, $month, $year, $invoice_name, false, $courseId);

        $hasPlanningItems = $items !== [];

        // Agenda invoices keep planning HT as the line source of truth.
        // On-demand invoices: HT from the form (convert TTC → HT when the user typed TTC).
        $amountHt = $hasPlanningItems
            ? round((float) $calculatedHt, 2)
            : Tools::invoiceHtFromForm(
                $request->input('amount_ht'),
                $request->input('amount_ttc'),
                $request->input('amount'),
            );

        if ($amountHt <= 0) {
            return redirect()->back()
                ->withInput()
                ->withErrors(['amount_ht' => __('messages.invoice_amount_must_be_positive')]);
        }

        $amountTtc = Tools::amountTtcFromHt($amountHt);

        [$bonusLabel, $bonusAmountTtc, $bonusError] = $this->parseBonusFromRequest($request, $hasPlanningItems);
        if ($bonusError !== null) {
            return redirect()->back()
                ->withInput()
                ->withErrors(['bonus_amount_ht' => $bonusError]);
        }

        if (! $hasPlanningItems) {
            $items = $this->invoiceService->buildOnDemandLines($request->description, $amountHt);
        }

        // Atomicité : création, PDF et liaison planning réussissent ou
        // échouent ensemble. La transaction couvre la base ; le fichier PDF
        // n'étant pas transactionnel, il est supprimé en compensation si une
        // étape échoue après son écriture (sauf s'il préexistait, ex. orphelin
        // d'un ancien échec, pour ne pas détruire un fichier qui n'est pas
        // le nôtre). Sans cela, un échec PDF laissait une facture en base
        // sans fichier et un trou apparent dans la numérotation.
        $pdfPath = "invoices/{$invoice_name}.pdf";
        $pdfExistedBefore = Storage::exists($pdfPath);
        $pdfWritten = false;

        try {
            DB::transaction(function () use (
                $request, $invoice_id, $bonusLabel, $bonusAmountTtc, $bill_date,
                $company, $school, $courseId, $amountTtc, $hasPlanningItems, $items,
                &$pdfWritten
            ) {
                // 1. Logique de création de l'enregistrement en base de données
                $invoice = Invoice::create([
                    'id' => $invoice_id,
                    'description' => $request->description,
                    'comment' => $request->input('comment') ?: null,
                    'bonus_label' => $bonusLabel,
                    'bonus_amount' => $bonusAmountTtc,
                    'bill_date' => Carbon::createFromFormat('d/m/Y', $bill_date)->format('Y-m-d'),
                    'company_id' => $company->id,
                    'school_id' => $school->id,
                    'course_id' => $courseId,
                    'amount' => $amountTtc,
                    'electronic_invoice_status' => ElectronicInvoiceStatus::Ready,
                    'electronic_status_at' => Carbon::now(),
                ]);

                if ($hasPlanningItems) {
                    $items = $this->invoiceService->appendBonusLine($invoice, $items);
                }

                // 2. Génération et enregistrement physique du fichier via le Service
                // Marqué avant l'appel pour couvrir une écriture partielle ;
                // sûr car la création ci-dessus a réservé ce numéro (PK).
                $pdfWritten = true;
                $this->invoiceService->saveToDisk($invoice, $items);

                // 3. Lier les sessions de planning à cette facture
                $this->invoiceService->linkPlanningToInvoice(
                    $school->id,
                    $request->month,
                    $request->year,
                    $invoice->id,
                    $courseId
                );
            });

            session()->flash('success', __('messages.invoice_saved_success', ['name' => $invoice_name]));

            if ($request->boolean('from_school_billing') && $school) {
                return redirect()->route('school.show', $school)->withFragment('billing');
            }

            return redirect(route('treasury.invoices.index'));
        } catch (\Throwable $e) {
            // Ne supprimer que le fichier écrit par cette requête : un échec
            // avant l'écriture (ex. numéro déjà pris) ne doit pas effacer le
            // PDF d'une autre facture.
            if ($pdfWritten && ! $pdfExistedBefore) {
                Storage::delete($pdfPath);
            }

            report($e);
            session()->flash('danger', __('messages.invoice_save_error'));

            return redirect()->back();
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(string $bill)
    {
        $invoice = Invoice::query()
            ->where('id', $bill)
            ->where('company_id', Auth::user()->company_id)
            ->firstOrFail();

        try {
            $file_path = $this->invoiceService->ensurePdfOnDisk($invoice);

            return Storage::download($file_path);
        } catch (\Throwable $e) {
            report($e);
            session()->flash('danger', __('messages.invoice_file_not_found'));

            return redirect()->back();
        }
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Invoice $invoice)
    {
        $this->authorizeInvoiceEditor();
        $this->authorizeInvoice($invoice);

        if ($redirect = $this->rejectLockedInvoice($invoice)) {
            return $redirect;
        }

        $hasAgendaItems = $invoice->hasLinkedSessions();

        return view('invoice.edit', compact('invoice', 'hasAgendaItems'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Invoice $invoice)
    {
        $this->authorizeInvoiceEditor();
        $this->authorizeInvoice($invoice);

        if ($redirect = $this->rejectLockedInvoice($invoice)) {
            return $redirect;
        }

        $this->mergeInvoiceDecimalFields($request);

        $validated = $request->validate([
            'id' => 'required',
            'description' => 'required',
            'comment' => 'nullable|string|max:2000',
            'bonus_label' => 'nullable|string|max:255',
            'bonus_amount' => 'nullable|numeric',
            'bonus_amount_ht' => 'nullable|numeric',
            'bonus_amount_ttc' => 'nullable|numeric',
            'amount' => 'nullable|numeric',
        ]);

        $amountHt = round(Tools::parseDecimal($request->input('amount')), 2);
        if ($amountHt <= 0) {
            return redirect()->back()
                ->withInput()
                ->withErrors(['amount' => __('messages.invoice_amount_must_be_positive')]);
        }

        $hasAgendaItems = $invoice->hasLinkedSessions();
        [$bonusLabel, $bonusAmountTtc, $bonusError] = $this->parseBonusFromRequest($request, $hasAgendaItems);
        if ($bonusError !== null) {
            return redirect()->back()
                ->withInput()
                ->withErrors(['bonus_amount_ht' => $bonusError]);
        }

        try {
            $invoice->description = $request->description;
            $invoice->comment = $request->input('comment') ?: null;
            $invoice->bonus_label = $bonusLabel;
            $invoice->bonus_amount = $bonusAmountTtc;
            $invoice->amount = Tools::amountTtcFromHt($amountHt);
            $invoice->created_at = $request->created_at;
            $invoice->paid_at = $request->paid_at;

            $invoice->save();

            $this->invoiceService->saveToDisk($invoice, $this->invoiceService->resolveLines($invoice));

            session()->flash('success', __('messages.invoice_updated_success', ['id' => $request->id]));

            return redirect(route('treasury.invoices.index'));
        } catch (\Exception $e) {
            report($e);

            session()->flash('danger', __('messages.invoice_update_error'));

            return redirect()->back();
        }
    }

    public function payed(string $invoice_id)
    {
        $bill = Invoice::query()
            ->where('company_id', Auth::user()->company_id)
            ->findOrFail($invoice_id);

        try {
            $wasPaid = $bill->paid_at !== null;
            $bill->paid_at = $wasPaid ? null : Carbon::now();
            $bill->save();
            session()->flash('success', $wasPaid
                ? __('messages.invoice_payment_cancelled_success', ['id' => $bill->id])
                : __('messages.invoice_paid_success', ['id' => $bill->id])
            );

            return redirect()->back();
        } catch (\Exception $e) {
            session()->flash('danger', __('messages.invoice_payment_error', ['message' => $e->getMessage()]));

            return redirect()->back();
        }
    }

    public function submitElectronic(
        Invoice $invoice,
        ElectronicInvoiceService $electronicInvoiceService,
        ElectronicInvoiceMonitor $monitor,
    ) {
        $this->authorizeInvoice($invoice);

        try {
            $electronicInvoiceService->submit($invoice);

            session()->flash('success', __('messages.electronic_invoice_submit_success', [
                'id' => Auth::user()->company->bill_prefix.$invoice->id,
            ]));
        } catch (ElectronicInvoiceException $e) {
            session()->flash('danger', $e->getMessage());

            if ($e->errors !== []) {
                session()->flash('warning', implode(' · ', $e->errors));
            }

            $monitor->warning('e-invoice submit failed', [
                'invoice_id' => $invoice->id,
                'message' => $e->getMessage(),
            ]);
        } catch (\Throwable $e) {
            session()->flash('danger', __('messages.electronic_invoice_submit_error', [
                'message' => $e->getMessage(),
            ]));

            $monitor->alert(
                'Échec émission e-facture',
                "Facture {$invoice->id} : {$e->getMessage()}",
                ['invoice_id' => $invoice->id],
            );
        }

        return redirect()->back();
    }

    private function authorizeInvoice(Invoice $invoice): void
    {
        if ($invoice->company_id !== Auth::user()->company_id) {
            abort(403);
        }
    }

    private function authorizeInvoiceEditor(): void
    {
        $user = Auth::user();

        if (! $user->isAdmin() && ! $user->isEditor()) {
            abort(403);
        }
    }

    private function rejectLockedInvoice(Invoice $invoice): ?\Illuminate\Http\RedirectResponse
    {
        $message = $invoice->alterationLockMessage();
        if ($message === null) {
            return null;
        }

        session()->flash('danger', $message);

        return redirect()->route('treasury.invoices.index');
    }

    private function mergeInvoiceDecimalFields(Request $request): void
    {
        foreach (['amount', 'amount_ht', 'amount_ttc', 'bonus_amount', 'bonus_amount_ht', 'bonus_amount_ttc'] as $field) {
            if (! $request->exists($field) || $request->input($field) === null || $request->input($field) === '') {
                continue;
            }

            $normalized = str_replace([' ', "\u{00A0}"], '', (string) $request->input($field));
            $normalized = str_replace(',', '.', $normalized);
            $request->merge([$field => $normalized]);
        }
    }

    /**
     * @return array{0: ?string, 1: ?float, 2: ?string}
     */
    private function parseBonusFromRequest(Request $request, bool $allowed): array
    {
        if (! $allowed) {
            return [null, null, null];
        }

        $bonusHt = Tools::invoiceOptionalHtFromForm(
            $request->input('bonus_amount_ht'),
            $request->input('bonus_amount_ttc'),
            $request->input('bonus_amount'),
        );

        if ($bonusHt === null) {
            return [null, null, null];
        }

        if ($bonusHt < 0) {
            return [null, null, __('messages.invoice_bonus_must_not_be_negative')];
        }

        $label = trim((string) $request->input('bonus_label', ''));
        if ($label === '') {
            $label = (string) __('messages.invoice_bonus_default_label');
        }

        return [$label, Tools::amountTtcFromHt($bonusHt), null];
    }

    private function resolveCourseForSchool(mixed $courseId, School $school): ?Course
    {
        if ($courseId === null || $courseId === '') {
            return null;
        }

        $course = Course::query()
            ->where('id', (int) $courseId)
            ->where('school_id', $school->id)
            ->first();

        if (! $course) {
            abort(403);
        }

        return $course;
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Invoice $invoice)
    {
        $this->authorizeInvoiceEditor();
        $this->authorizeInvoice($invoice);

        try {
            if ($redirect = $this->rejectLockedInvoice($invoice)) {
                return $redirect;
            }

            $invoice->delete();
            $planning_list = Planning::where('invoice_id', Auth::user()->company->bill_prefix.$invoice->id)->get();

            foreach ($planning_list as $id) {
                $planning = Planning::find($id['id']);
                $planning->invoice_id = '';
                $planning->update();
            }

            session()->flash('success', __('messages.invoice_deleted_success', [
                'name' => Auth::user()->company->bill_prefix.$invoice->id,
            ]));

            return redirect()->back();
        } catch (\Exception $e) {
            session()->flash('danger', __('messages.invoice_delete_error'));

            // session()->flash('danger', $e->getMessage());
            return redirect()->back();
        }
    }
}
