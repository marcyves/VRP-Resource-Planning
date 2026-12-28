<?php

namespace App\Http\Controllers;

use App\Http\Utility\Tools;
use App\Models\Course;
use App\Models\Group;
use App\Models\GroupCourse;
use App\Models\Planning;
use App\Models\School;
use App\Support\PlanningBillingSummary;
use App\Support\SchoolCourseOptions;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PlanningController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    /**
     * Clear school/course context and return to the agenda school selection (all schools).
     */
    public function schools()
    {
        session()->forget('course');
        session()->forget('course_id');
        session()->forget('school');
        session()->forget('school_id');

        return redirect()->route('planning.index');
    }

    public function selectSchool(Request $request)
    {
        $validated = $request->validate([
            'school_id' => 'required|exists:schools,id',
        ]);

        $school = SchoolCourseOptions::schoolsFor(Auth::user())
            ->firstWhere('id', (int) $validated['school_id']);

        if (! $school) {
            abort(403);
        }

        session()->put('school', $school->name);
        session()->put('school_id', $school->id);
        session()->put('last_school_id', $school->id);
        session()->forget('course');
        session()->forget('course_id');

        return redirect()->to($this->planningContextRedirectUrl($request, $school));
    }

    public function selectCourse(Request $request)
    {
        $validated = $request->validate([
            'course_id' => 'nullable|exists:courses,id',
        ]);

        if (empty($validated['course_id'])) {
            session()->forget('course');
            session()->forget('course_id');

            return redirect()->to($this->planningContextRedirectUrl($request));
        }

        $course = Course::query()
            ->active()
            ->whereHas('school', fn ($query) => $query->where('company_id', Auth::user()->company_id))
            ->findOrFail($validated['course_id']);

        $this->syncPlanningBreadcrumbContext($course);

        return redirect()->to($this->planningContextRedirectUrl($request));
    }

    public function index(Request $request)
    {

        $current_semester = Tools::getCurrentSemester($request);
        $current_year = Tools::getCurrentYear($request);
        $current_month = Tools::getCurrentMonth($request);

        return $this->buildPlanning($request, $current_semester, $current_month, $current_year);
    }

    public function previous(Request $request)
    {
        return $this->navigatePlanning($request, -1);
    }

    public function next(Request $request)
    {
        return $this->navigatePlanning($request, 1);
    }

    private function navigatePlanning(Request $request, int $direction)
    {
        $current_semester = Tools::getCurrentSemester($request);
        $current_year = Tools::getCurrentYear($request);
        $current_month = Tools::getCurrentMonth($request);
        $planningView = Tools::getPlanningView($request);
        $weekStart = Tools::getPlanningWeekStart($request, $current_year, $current_month);
        $shifted = Tools::shiftPlanningPeriod($planningView, $weekStart, $current_year, $current_month, $direction);

        session([
            'planning_week_start' => $shifted['week_start']->toDateString(),
            'current_year' => $shifted['year'],
            'current_month' => $shifted['month'],
        ]);

        return $this->buildPlanning($request, $current_semester, $shifted['month'], $shifted['year']);
    }

    private function buildPlanning(Request $request, $current_semester, $current_month, $current_year)
    {

        $current_day = now()->format('d');
        $planningView = Tools::getPlanningView($request);
        $weekStart = Tools::getPlanningWeekStart($request, (int) $current_year, (int) $current_month);

        $schools = Auth::user()->getSchools();

        if ($school_id = session()->get('school_id')) {
            $years = Course::where('school_id', $school_id)
                ->select(['year'])
                ->distinct()
                ->orderBy('year', 'asc')
                ->get();
        } else {
            $years = $schools->getYears();
        }

        if ($planningView === 'week') {
            $weekEndExclusive = $weekStart->copy()->addWeek();
            $planning = Planning::getDetailsBetween(
                $weekStart->format('Y-m-d H:i:s'),
                $weekEndExclusive->format('Y-m-d H:i:s')
            );
            $calendarDays = collect(range(0, 6))->map(fn ($offset) => $weekStart->copy()->addDays($offset));
        } else {
            $planning = Planning::getDetails((string) $current_year, (string) $current_month);
            $calendarDays = null;
        }

        $billingSummary = PlanningBillingSummary::fromPlanning($planning);
        $billingSchools = $billingSummary['schools'];
        $monthly_hours = $billingSummary['hours'];
        $monthly_gain = $billingSummary['gain'];

        $months = Tools::getMonthNames();         // generate month names according to the current locale
        $weekdays = collect(Carbon::getDays())->map(fn ($dayName) => ucfirst(Carbon::create($dayName)->dayName)); // generate day names according to the current locale
        $weekdays->push($weekdays[0]);         // Week starts on Monday
        $weekdays->shift();

        $locale = \App\Support\TerminologyLocale::normalizeBaseLocale(app()->getLocale());
        if ($planningView === 'week') {
            $weekEnd = $weekStart->copy()->addDays(6);
            $start = $weekStart->copy()->locale($locale);
            $end = $weekEnd->copy()->locale($locale);
            $periodTitle = $start->isSameMonth($end)
                ? $start->translatedFormat('j').'–'.$end->translatedFormat('j M Y')
                : $start->translatedFormat('j M').' – '.$end->translatedFormat('j M Y');
        } else {
            $periodTitle = ucfirst(Carbon::create((int) $current_year, (int) $current_month, 1)->locale($locale)->translatedFormat('F')).' '.$current_year;
        }

        return view('planning.index', compact(
            'planning',
            'years',
            'months',
            'weekdays',
            'current_year',
            'current_month',
            'current_day',
            'monthly_gain',
            'monthly_hours',
            'billingSchools',
            'planningView',
            'calendarDays',
            'periodTitle',
        ));
    }

    /**
     * Accept course/date selection and redirect to the create form (PRG).
     */
    public function startCreate(Request $request)
    {
        $validated = $request->validate([
            'date' => 'required|date',
            'course' => 'nullable|exists:courses,id',
            'hour' => 'nullable|integer|min:8|max:19',
            'minutes' => 'nullable|integer|min:0|max:59',
        ]);

        $courseId = $validated['course'] ?? session('course_id');

        if (! $courseId) {
            return redirect()
                ->route('planning.index')
                ->with('danger', __('messages.planning_select_course_first'));
        }

        $this->companyCourse($courseId);

        $request->session()->put('planning_create_date', $validated['date']);
        $request->session()->put('planning_create_course_id', $courseId);
        $request->session()->put('planning_create_hour', (int) ($validated['hour'] ?? 8));
        $request->session()->put('planning_create_minutes', (int) ($validated['minutes'] ?? 0));

        return redirect()->route('planning.create');
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request)
    {
        if ($request->old('date')) {
            $request->session()->put('planning_create_date', $request->old('date'));
        }
        if ($request->old('course')) {
            $request->session()->put('planning_create_course_id', $request->old('course'));
        }

        $date = $request->session()->get('planning_create_date');
        $courseId = $request->session()->get('planning_create_course_id');

        if (! $date || ! $courseId) {
            return redirect()->route('planning.index');
        }

        $course = $this->companyCourse($courseId);
        $school = $course->getSchool();

        session()->put('course', $course->name);
        session()->put('course_id', $course->id);
        session()->put('school', $school->name);
        session()->put('school_id', $school->id);

        $groups = $course->getLinkedGroups(true);
        $session_length = Tools::parseSessionLengthHours(old('session_length', $course->session_length));
        $hour = (int) old('hour', $request->session()->get('planning_create_hour', 8));
        $minutes = (int) old('minutes', $request->session()->get('planning_create_minutes', 0));

        if (old('end_hour') !== null && old('end_hour') !== '') {
            $end = Carbon::createFromFormat(
                'Y-m-d H:i:s',
                sprintf('%s %02d:%02d:00', $date, (int) old('end_hour'), (int) old('end_minutes', 0))
            );
        } else {
            $end = Tools::planningEndFromSessionLength($date, $hour, $minutes, $session_length);
        }

        $end_hour = (int) $end->format('G');
        $end_minutes = (int) $end->format('i');
        $hourlyRate = (float) $course->rate;
        $begin = Carbon::createFromFormat(
            'Y-m-d H:i:s',
            sprintf('%s %02d:%02d:00', $date, $hour, $minutes)
        );
        $billedAmount = Tools::planningGain(
            $begin->format('Y-m-d H:i:s'),
            $end->format('Y-m-d H:i:s'),
            $hourlyRate,
            1.0
        );

        return view('planning.create', compact(
            'date',
            'groups',
            'session_length',
            'course',
            'hour',
            'minutes',
            'end_hour',
            'end_minutes',
            'hourlyRate',
            'billedAmount',
        ));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $group_id = (int) $request->group;
        $course_id = (int) $request->course;

        if ($course_id === 0 && session('course_id') !== null) {
            $course_id = (int) session('course_id');
        }

        if ($request->filled('session_length')) {
            $request->merge([
                'session_length' => str_replace(',', '.', (string) $request->input('session_length')),
            ]);
        }

        $planningFields = $request->validate([
            'date' => 'required|date',
            'hour' => 'required|integer|min:0|max:23',
            'minutes' => 'required|integer|min:0|max:59',
            'end_hour' => 'required|integer|min:0|max:23',
            'end_minutes' => 'required|integer|min:0|max:59',
            'session_length' => 'required|numeric|min:0',
            'course' => 'required|exists:courses,id',
        ]);

        $course_id = (int) $planningFields['course'];
        $this->companyCourse($course_id);
        $session_length = Tools::parseSessionLengthHours($planningFields['session_length']);
        $date = $planningFields['date'];
        $hour = $planningFields['hour'];
        $minutes = $planningFields['minutes'];
        $end_hour = $planningFields['end_hour'];
        $end_minutes = $planningFields['end_minutes'];

        if ($group_id === 0) {
            $groupFields = $request->validate([
                'name' => 'required|max:80',
                'short_name' => 'required|min:3',
                'size' => 'required|min:0',
                'year' => 'nullable|digits:4',
            ]);

            try {
                $group = Group::create([
                    'name' => $groupFields['name'],
                    'short_name' => $groupFields['short_name'],
                    'size' => $groupFields['size'],
                    'company_id' => Auth::user()->company_id,
                    'year' => $groupFields['year'] ?? now()->format('Y'),
                    'active' => true,
                ]);

                GroupCourse::create([
                    'group_id' => $group->id,
                    'course_id' => $course_id,
                ]);

                $group_id = $group->id;

                session()->flash('success', __('messages.group_saved_success'));
            } catch (\Exception $e) {
                session()->flash('danger', __('messages.group_save_error'));

                return redirect()->route('planning.create')->withInput();
            }
        } else {
            $request->validate([
                'group' => 'required|integer|exists:groups,id',
            ]);
            $group_id = (int) $request->group;
            $this->companyGroup($group_id);
        }

        session(['current_year' => substr($date, 0, 4)]);
        session(['current_month' => substr($date, 5, 2)]);
        session(['current_day' => substr($date, -2)]);

        $begin = date('Y-m-d H:i:s', strtotime("$date $hour:$minutes:0"));
        $end = date('Y-m-d H:i:s', strtotime("$date $end_hour:$end_minutes:0"));

        if (strtotime($end) <= strtotime($begin)) {
            $end = Tools::planningEndFromSessionLength($date, $hour, $minutes, $session_length)
                ->format('Y-m-d H:i:s');
        }

        session()->remove('course');
        session()->remove('course_id');

        try {
            Planning::create([
                'begin' => $begin,
                'end' => $end,
                'location' => 'na',
                'group_id' => $group_id,
                'course_id' => $course_id,
            ]);

            session()->flash('success', __('messages.planning_session_saved_success', ['date' => $begin]));

            return redirect(route('planning.index'));
        } catch (\Exception $e) {
            session()->flash('danger', __('messages.planning_session_save_error'));

            return redirect()->route('planning.create')->withInput();
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(Planning $planning)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        $planning = $this->companyPlanning($id);
        $current_group = Group::forCompany(Auth::user()->company_id)->find($planning->group_id);
        $course = $this->companyCourse($planning->course_id);
        $this->syncPlanningBreadcrumbContext($course);
        $groups = $course->getLinkedGroups(true);
        if ($current_group && $groups->where('id', $current_group->id)->isEmpty()) {
            $groups = $groups->push($current_group);
        }
        $courses = SchoolCourseOptions::coursesForCompany(
            Auth::user(),
            (int) $planning->course_id
        );

        $courseRates = $courses
            ->mapWithKeys(fn (Course $item) => [(string) $item->id => (float) $item->rate])
            ->all();
        $courseRates[(string) $course->id] = (float) $course->rate;
        $hourlyRate = (float) $course->rate;
        $billedAmount = Tools::planningGain($planning->begin, $planning->end, $hourlyRate, $planning->billable_rate);

        $months = Tools::getMonthNames();
        $beginYear = (int) Carbon::parse($planning->begin)->year;
        $years = range($beginYear - 2, $beginYear + 2);

        return view('planning.edit', compact(
            'planning',
            'current_group',
            'groups',
            'courses',
            'months',
            'years',
            'courseRates',
            'hourlyRate',
            'billedAmount',
        ));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, int $id)
    {
        $planning = $this->companyPlanning($id);

        $validated = $request->validate([
            'day' => 'required|integer|min:1|max:31',
            'month' => 'required|integer|min:1|max:12',
            'year' => 'required|integer|min:2000|max:2100',
            'hour' => 'required|integer|min:0|max:23',
            'minutes' => 'required|integer|min:0|max:59',
            'end_hour' => 'required|integer|min:0|max:23',
            'end_minutes' => 'required|integer|min:0|max:59',
            'group_id' => 'required|integer',
            'course_id' => 'required|integer',
            'billable_rate' => 'nullable|numeric|min:0',
        ]);

        $this->companyGroup($validated['group_id']);
        $course = $this->companyCourse($validated['course_id']);

        if (! checkdate($validated['month'], $validated['day'], $validated['year'])) {
            return redirect()->back()->withInput()
                ->withErrors(['day' => __('messages.planning_session_update_error')]);
        }

        try {
            if ($planning->invoice_id) {
                session()->flash('danger', __('messages.session_locked_by_invoice'));

                return redirect()->back();
            }

            $session_length = $planning->GetSessionLength();

            $day = $validated['day'];
            $month = $validated['month'];
            $year = $validated['year'];

            $date = "$year-$month-$day";

            $hour = $validated['hour'];
            $minutes = $validated['minutes'];

            $end_hour = $validated['end_hour'];
            $end_minutes = $validated['end_minutes'];

            $begin = date('Y-m-d H:i:s', strtotime("$date $hour:$minutes:0"));
            // TODO session length is bugged
            $end = date('Y-m-d H:i:s', strtotime("$date $end_hour:$end_minutes:0"));

            $planning->begin = $begin;
            $planning->end = $end;
            if (strtotime($end) <= strtotime($begin)) {
                return redirect()->back()->withInput()
                    ->withErrors(['end_hour' => __('messages.planning_session_update_error')]);
            }

            $planning->group_id = $validated['group_id'];
            $planning->course_id = $validated['course_id'];
            $planning->billable_rate = $validated['billable_rate'] ?? $planning->billable_rate;

            $planning->save();

            $this->syncPlanningBreadcrumbContext($course);

            session()->flash('success', __('messages.planning_session_updated_success'));
        } catch (\Exception $e) {
            session()->flash('danger', __('messages.planning_session_update_error'));

            // session()->flash('danger', $e->getMessage());
            return redirect()->back();
        }
        $schoolId = session('school_id');

        if ($schoolId) {
            return redirect()->route('school.show', ['school' => $schoolId, 'panel' => 'billing']);
        }

        return redirect()->route('planning.index');
    }

    /**
     * Duplicate a session to tomorrow, next week, or a custom date.
     */
    public function duplicate(Request $request, string $id)
    {
        $validated = $request->validate([
            'offset' => 'required|in:tomorrow,next_week,custom',
            'date' => 'required_if:offset,custom|nullable|date',
        ]);

        $source = $this->companyPlanning($id);

        try {
            if ($source->invoice_id) {
                session()->flash('danger', __('messages.session_locked_by_invoice'));

                return redirect()->back();
            }

            $begin = Carbon::parse($source->begin);
            $end = Carbon::parse($source->end);

            $newBegin = match ($validated['offset']) {
                'tomorrow' => $begin->copy()->addDay(),
                'next_week' => $begin->copy()->addWeek(),
                'custom' => Carbon::parse($validated['date'])->setTimeFromTimeString($begin->format('H:i:s')),
            };

            $newEnd = match ($validated['offset']) {
                'tomorrow' => $end->copy()->addDay(),
                'next_week' => $end->copy()->addWeek(),
                'custom' => $newBegin->copy()->addMinutes($begin->diffInMinutes($end)),
            };

            $collision = Planning::where('group_id', $source->group_id)
                ->where('begin', '<', $newEnd)
                ->where('end', '>', $newBegin)
                ->exists();

            if ($collision) {
                session()->flash('danger', __('messages.planning_session_duplicate_collision'));

                return redirect()->back();
            }

            Planning::create([
                'begin' => $newBegin->format('Y-m-d H:i:s'),
                'end' => $newEnd->format('Y-m-d H:i:s'),
                'location' => $source->location,
                'group_id' => $source->group_id,
                'course_id' => $source->course_id,
                'billable_rate' => $source->billable_rate,
            ]);

            session(['current_year' => $newBegin->year]);
            session(['current_month' => $newBegin->month]);

            session()->flash('success', __('messages.planning_session_duplicated_success', [
                'date' => $newBegin->format('d/m/Y H:i'),
            ]));
        } catch (\Exception $e) {
            session()->flash('danger', __('messages.planning_session_duplicate_error'));

            return redirect()->back();
        }

        return redirect()->route('planning.index');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $planning = $this->companyPlanning($id);

        try {
            if ($planning->invoice_id) {
                session()->flash('danger', __('messages.session_locked_by_invoice'));

                return redirect()->back();
            }

            $planning->delete();

            session()->flash('success', __('messages.planning_session_deleted_success'));
        } catch (\Exception $e) {
            session()->flash('danger', __('messages.planning_session_delete_error'));

            // session()->flash('danger', $e->getMessage());
            return redirect()->back();
        }

        return redirect(route('planning.index'));
    }

    private function companyPlanning(string|int $id): Planning
    {
        return Planning::forCompany(Auth::user()->company_id)->findOrFail($id);
    }

    private function companyCourse(string|int $id): Course
    {
        return Course::query()
            ->whereHas('school', fn ($query) => $query->where('company_id', Auth::user()->company_id))
            ->findOrFail($id);
    }

    private function companyGroup(string|int $id): Group
    {
        return Group::forCompany(Auth::user()->company_id)->findOrFail($id);
    }

    private function syncPlanningBreadcrumbContext(Course $course): void
    {
        $school = $course->getSchool();

        session()->put('course', $course->name);
        session()->put('course_id', $course->id);
        session()->put('school', $school->name);
        session()->put('school_id', $school->id);
    }

    private function planningContextRedirectUrl(Request $request, ?School $school = null): string
    {
        $redirect = $request->input('redirect');

        if (is_string($redirect) && $redirect !== '' && str_starts_with($redirect, url('/'))) {
            if ($school !== null) {
                $rewritten = $this->rewriteSchoolScopedRedirect($redirect, $school);
                if ($rewritten !== null) {
                    return $rewritten;
                }
            }

            return $redirect;
        }

        return route('planning.index');
    }

    /**
     * On school show/edit, changing the breadcrumb school must open that school
     * (not bounce back to the previous school URL which re-binds session).
     */
    private function rewriteSchoolScopedRedirect(string $redirect, School $school): ?string
    {
        $path = parse_url($redirect, PHP_URL_PATH) ?? '';
        $query = parse_url($redirect, PHP_URL_QUERY);

        if (preg_match('#/school/\d+/edit/?$#', $path)) {
            $url = route('school.edit', $school->id);

            return $query ? "{$url}?{$query}" : $url;
        }

        if (preg_match('#/school/\d+/?$#', $path)) {
            $url = route('school.show', $school);

            return $query ? "{$url}?{$query}" : $url;
        }

        return null;
    }
}
