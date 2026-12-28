<?php

namespace App\Http\Controllers;

use App\Models\CalendarMapping;
use App\Models\CalendarSource;
use App\Models\Course;
use App\Models\Group;
use App\Models\School;
use App\Services\CalendarService;
use App\Support\SafeRemoteUrl;
use App\Support\SchoolCourseOptions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class CalendarFileController extends Controller
{
    protected $calendarService;

    public function __construct(CalendarService $calendarService)
    {
        $this->calendarService = $calendarService;
    }

    public function index()
    {
        // On récupère tous les fichiers .ics du dossier
        $files = [];
        /** @var \App\Models\User $user */
        $user = Auth::user();
        $schools = SchoolCourseOptions::schoolsFor($user);
        $sources = CalendarSource::with('school')
            ->whereHas('school', fn ($query) => $query->where('company_id', $user->company_id))
            ->latest()
            ->get();

        return view('calendar.manage', compact('files', 'schools', 'sources'));
    }

    public function upload(Request $request)
    {
        $request->validate([
            'school_id' => [
                'required',
                Rule::exists('schools', 'id')->where(
                    fn ($query) => $query->where('company_id', Auth::user()->company_id)
                ),
            ],
            'ics_file' => 'nullable|required_without:ics_url|file|max:5120',
            'ics_url' => [
                'nullable',
                'url',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value && ! SafeRemoteUrl::isSafe((string) $value)) {
                        $fail(__('validation.url'));
                    }
                },
            ],
        ]);

        $path = null;
        $url = $request->ics_url;

        if ($request->hasFile('ics_file')) {
            $storagePath = $request->file('ics_file')->store('calendars');
            $originalName = $request->file('ics_file')->getClientOriginalName();
            $url = null;
        } elseif ($request->ics_url) {
            $storagePath = null;
            $url = $request->ics_url;
            $originalName = 'Flux distant: '.parse_url($url, PHP_URL_HOST);
        }

        $source = CalendarSource::create([
            'school_id' => $request->school_id,
            'filename' => $originalName, // Nom lisible
            'storage_path' => $storagePath, // Chemin réel pour Storage::get()
            'url' => $url,
        ]);

        // On passe l'objet complet au service
        $labels = $this->calendarService->getUniqueLabelsFromIcs($source);

        // Récupérer les mappings existants pour cette école
        $existingMappings = CalendarMapping::where('school_id', $request->school_id)
            ->whereIn('ics_label', $labels)
            ->get()
            ->keyBy('ics_label');

        $exampleEvent = $this->calendarService->getFirstEventDetails($source);

        $icsFields = [
            'summary' => 'Titre (Summary)',
            'description' => 'Description',
            'location' => 'Lieu (Location)',
        ];
        // Par défaut, on extrait les labels depuis le 'summary'
        // Mais l'utilisateur pourra changer ce choix sur l'écran suivant
        $labels = $this->calendarService->getUniqueLabelsFromIcs($source, 'summary');

        // 4. Redirection vers la vue de mapping en passant l'ID de la source
        /** @var \App\Models\User $user */
        $user = Auth::user();

        return view('calendar.mapping', [
            'source' => $source,
            'labels' => $labels,
            'exampleEvent' => $exampleEvent,
            'icsFields' => $icsFields,
            'existingMappings' => $existingMappings,
            'courses' => $source->school
                ? SchoolCourseOptions::coursesForSchool($source->school, $user)
                : collect(),
            'groups' => $user->getGroups(),
        ]);
    }

    public function import(Request $request)
    {
        $validated = $request->validate([
            'source_id' => 'required|integer',
            'ics_source_field' => 'nullable|in:summary,description,location',
            'mappings' => 'nullable|array',
            'mappings.*.course_id' => 'nullable|integer',
            'mappings.*.group_id' => 'nullable|integer',
        ]);

        $source = $this->companySource((int) $validated['source_id']);
        $sourceField = $validated['ics_source_field'] ?? 'summary';
        $mappings = $this->tenantMappings($validated['mappings'] ?? []);

        foreach ($mappings as $label => $ids) {
            if (empty($ids['course_id']) && empty($ids['group_id'])) {
                continue;
            }

            // On enregistre le mapping (on peut adapter pour stocker les deux IDs)
            CalendarMapping::updateOrCreate(
                ['school_id' => $source->school_id, 'ics_label' => $label],
                [
                    'mappable_type' => ! empty($ids['course_id']) ? Course::class : (! empty($ids['group_id']) ? Group::class : null),
                    'mappable_id' => $ids['course_id'] ?: ($ids['group_id'] ?: null),
                ]
            );
        }

        // Lancer le service avec les nouvelles règles
        $stats = $this->calendarService->executeFinalImport($source, $mappings, $sourceField);

        return redirect()->route('calendar.index')->with(
            'success',
            "Importation réussie : {$stats['created']} sessions créées, {$stats['skipped']} ignorées (déjà existantes)."
        );
    }

    public function reimport(CalendarSource $source)
    {
        $this->authorizeSource($source);
        // On récupère les mappings existants pour cette école
        $mappingsRecords = CalendarMapping::where('school_id', $source->school_id)->get();

        $mappings = [];
        foreach ($mappingsRecords as $record) {
            $mappings[$record->ics_label] = [
                'course_id' => $record->mappable_type === Course::class ? $record->mappable_id : null,
                'group_id' => $record->mappable_type === Group::class ? $record->mappable_id : null,
            ];
        }

        $mappings = $this->tenantMappings($mappings);

        // On lance l'import avec le champ par défaut 'summary'
        // (on pourrait stocker le dernier champ utilisé dans CalendarSource si besoin)
        $stats = $this->calendarService->executeFinalImport($source, $mappings, 'summary');

        return redirect()->route('calendar.index')->with(
            'success',
            "Mise à jour réussie : {$stats['created']} nouvelles sessions créées, {$stats['skipped']} ignorées (déjà existantes)."
        );
    }

    public function destroy(CalendarSource $source)
    {
        $this->authorizeSource($source);
        try {
            // 1. Suppression du fichier physique
            if ($source->storage_path && Storage::exists($source->storage_path)) {
                Storage::delete($source->storage_path);
            }

            // 2. Suppression de l'entrée en base
            $deleted = $source->delete();

            if ($deleted) {
                return redirect()->route('calendar.index')
                    ->with('success', 'Le fichier et toutes les sessions associées ont été supprimés.');
            }

            return redirect()->back()->with('error', 'La suppression a échoué en base de données.');
        } catch (\Exception $e) {
            return redirect()->back()
                ->with('error', 'Erreur lors de la suppression : '.$e->getMessage());
        }
    }

    private function companySource(int $sourceId): CalendarSource
    {
        return CalendarSource::query()
            ->whereHas('school', fn ($query) => $query->where('company_id', Auth::user()->company_id))
            ->findOrFail($sourceId);
    }

    private function authorizeSource(CalendarSource $source): void
    {
        $belongsToCompany = School::query()
            ->whereKey($source->school_id)
            ->where('company_id', Auth::user()->company_id)
            ->exists();

        abort_unless($belongsToCompany, 404);
    }

    /**
     * Drop mapping targets that do not belong to the current company.
     *
     * @param  array<string, array{course_id?: mixed, group_id?: mixed}>  $mappings
     * @return array<string, array{course_id: int|null, group_id: int|null}>
     */
    private function tenantMappings(array $mappings): array
    {
        $companyId = Auth::user()->company_id;
        $clean = [];

        foreach ($mappings as $label => $ids) {
            $courseId = ! empty($ids['course_id']) ? (int) $ids['course_id'] : null;
            $groupId = ! empty($ids['group_id']) ? (int) $ids['group_id'] : null;

            if ($courseId && ! Course::query()
                ->whereKey($courseId)
                ->whereHas('school', fn ($query) => $query->where('company_id', $companyId))
                ->exists()) {
                $courseId = null;
            }

            if ($groupId && ! Group::forCompany($companyId)->whereKey($groupId)->exists()) {
                $groupId = null;
            }

            $clean[$label] = ['course_id' => $courseId, 'group_id' => $groupId];
        }

        return $clean;
    }
}
