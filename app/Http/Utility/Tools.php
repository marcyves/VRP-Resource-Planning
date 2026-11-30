<?php

namespace App\Http\Utility;

use App\Models\Planning;
use Carbon\Carbon;
use Illuminate\Http\Request;

class Tools
{
    public static function getCurrentDay(Request $request)
    {
        if (isset($request->current_day)) {
            $current_day = $request->current_day + 1;
            session(['current_day' => $current_day]);
        } else {
            $current_day = session('current_day');
            if (! isset($current_day)) {
                $current_day = now()->format('d');
            }
        }

        return $current_day;
    }

    public static function getCurrentYear(Request $request)
    {

        if (isset($request->current_year)) {
            $current_year = $request->current_year;
            session(['current_year' => $current_year]);
        } else {
            $current_year = session('current_year');
            if (! isset($current_year)) {
                $current_year = now()->format('Y');
            }
        }

        return (int) $current_year;
    }

    public static function getCurrentMonth(Request $request)
    {
        if (isset($request->current_month)) {
            $current_month = $request->current_month + 1;
            session(['current_month' => $current_month]);
        } else {
            $current_month = session('current_month');
            if (! isset($current_month)) {
                $current_month = now()->format('m');
            }
        }

        return (int) $current_month;
    }

    /**
     * @return 'month'|'week'
     */
    public static function getPlanningView(Request $request): string
    {
        $view = $request->input('view', session('planning_view', 'month'));

        if (! in_array($view, ['month', 'week'], true)) {
            $view = 'month';
        }

        session(['planning_view' => $view]);

        return $view;
    }

    public static function getPlanningWeekStart(Request $request, int $year, int $month): Carbon
    {
        $monthChanged = $request->has('current_month');

        if ($request->filled('week_start') && ! $monthChanged) {
            $start = Carbon::parse($request->input('week_start'))->startOfWeek(Carbon::MONDAY);
        } elseif (! $monthChanged && session('planning_week_start')) {
            $start = Carbon::parse((string) session('planning_week_start'))->startOfWeek(Carbon::MONDAY);
        } else {
            $today = now();
            $anchor = ((int) $today->year === $year && (int) $today->month === $month)
                ? $today->copy()
                : Carbon::create($year, $month, 1);
            $start = $anchor->startOfWeek(Carbon::MONDAY);
        }

        session(['planning_week_start' => $start->toDateString()]);

        return $start;
    }

    /**
     * @return array{week_start: Carbon, year: int, month: int}
     */
    public static function shiftPlanningPeriod(string $view, Carbon $weekStart, int $year, int $month, int $direction): array
    {
        if ($view === 'week') {
            $start = $weekStart->copy()->addWeeks($direction)->startOfWeek(Carbon::MONDAY);

            return [
                'week_start' => $start,
                'year' => $start->year,
                'month' => $start->month,
            ];
        }

        $cursor = Carbon::create($year, $month, 1)->addMonths($direction);

        return [
            'week_start' => $cursor->copy()->startOfWeek(Carbon::MONDAY),
            'year' => $cursor->year,
            'month' => $cursor->month,
        ];
    }

    public const WEEK_AGENDA_START_HOUR = 8;

    public const WEEK_AGENDA_END_HOUR = 20;

    public const VAT_MULTIPLIER = 1.2;

    /**
     * Hour labels for the week grid (8h … 20h).
     *
     * @return list<int>
     */
    public static function weekAgendaHours(): array
    {
        return range(self::WEEK_AGENDA_START_HOUR, self::WEEK_AGENDA_END_HOUR);
    }

    /**
     * @return array{top: float, height: float, visible: bool}
     */
    public static function weekEventPosition(Carbon $begin, Carbon $end): array
    {
        $startBound = self::WEEK_AGENDA_START_HOUR * 60;
        $endBound = self::WEEK_AGENDA_END_HOUR * 60;
        $span = $endBound - $startBound;

        $beginMinutes = ($begin->hour * 60) + $begin->minute;
        $endMinutes = ($end->hour * 60) + $end->minute;

        if ($end->toDateString() !== $begin->toDateString() && $endMinutes === 0) {
            $endMinutes = 24 * 60;
        }

        $clampedStart = max($beginMinutes, $startBound);
        $clampedEnd = min($endMinutes, $endBound);

        if ($clampedEnd <= $clampedStart || $clampedStart >= $endBound || $clampedEnd <= $startBound) {
            return [
                'top' => 0.0,
                'height' => 0.0,
                'visible' => false,
            ];
        }

        return [
            'top' => (($clampedStart - $startBound) / $span) * 100,
            'height' => (($clampedEnd - $clampedStart) / $span) * 100,
            'visible' => true,
        ];
    }

    public static function parseDecimal(mixed $value): float
    {
        return (float) str_replace(',', '.', (string) $value);
    }

    public static function courseTotalHours(mixed $sessions, mixed $sessionLength): float
    {
        return round(self::parseDecimal($sessions) * self::parseDecimal($sessionLength), 2);
    }

    /**
     * Hourly rate stored on courses is always HT (4 decimals for VAT round-trip).
     *
     * @param  'ht'|'ttc'|string  $basis
     */
    public static function hourlyRateHt(mixed $amount, string $basis = 'ttc'): float
    {
        $rate = self::parseDecimal($amount);

        if ($basis !== 'ht') {
            $ttc = round($rate, 2);

            return round($ttc / self::VAT_MULTIPLIER, 4);
        }

        return round($rate, 4);
    }

    /**
     * Display TTC from stored HT — 2 decimals for UI and invoices.
     */
    public static function hourlyRateTtc(mixed $htAmount): float
    {
        return round(self::parseDecimal($htAmount) * self::VAT_MULTIPLIER, 2);
    }

    public static function vatRatePercent(): float
    {
        return round((self::VAT_MULTIPLIER - 1) * 100, 2);
    }

    public static function vatRateLabel(): string
    {
        $percent = self::vatRatePercent();
        $formatted = fmod($percent, 1.0) === 0.0
            ? (string) (int) $percent
            : rtrim(rtrim(number_format($percent, 2, '.', ''), '0'), '.');

        return $formatted.'%';
    }

    public static function amountHtFromTtc(mixed $ttc): float
    {
        return round(self::parseDecimal($ttc) / self::VAT_MULTIPLIER, 2);
    }

    public static function amountTtcFromHt(mixed $ht): float
    {
        return round(self::parseDecimal($ht) * self::VAT_MULTIPLIER, 2);
    }

    /**
     * HT source of truth for an on-demand invoice form.
     * A positive HT wins; otherwise TTC (including legacy `amount`) is converted.
     * Zero and negative values are returned so callers can reject them.
     */
    public static function invoiceHtFromForm(mixed $amountHt, mixed $amountTtc, mixed $legacyAmount = null): float
    {
        $ht = self::optionalDecimal($amountHt);
        if ($ht !== null && $ht > 0) {
            return round($ht, 2);
        }

        foreach ([$amountTtc, $legacyAmount] as $candidate) {
            $ttc = self::optionalDecimal($candidate);
            if ($ttc !== null && $ttc > 0) {
                return self::amountHtFromTtc($ttc);
            }
        }

        if ($ht !== null) {
            return round($ht, 2);
        }

        foreach ([$amountTtc, $legacyAmount] as $candidate) {
            $ttc = self::optionalDecimal($candidate);
            if ($ttc !== null) {
                return self::amountHtFromTtc($ttc);
            }
        }

        return 0.0;
    }

    /**
     * Optional extra line (prime hors cours). Empty or zero → null (no line).
     * Negative values are returned so callers can reject them.
     */
    public static function invoiceOptionalHtFromForm(mixed $amountHt, mixed $amountTtc, mixed $legacyAmount = null): ?float
    {
        $candidates = [
            self::optionalDecimal($amountHt),
            self::optionalDecimal($amountTtc),
            self::optionalDecimal($legacyAmount),
        ];

        $hasNegative = false;
        $hasPositive = false;

        foreach ($candidates as $value) {
            if ($value === null) {
                continue;
            }

            $rounded = round($value, 2);
            if ($rounded < 0) {
                $hasNegative = true;
            } elseif ($rounded > 0) {
                $hasPositive = true;
            }
        }

        if (! $hasNegative && ! $hasPositive) {
            return null;
        }

        return self::invoiceHtFromForm($amountHt, $amountTtc, $legacyAmount);
    }

    private static function optionalDecimal(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_string($value) && trim($value) === '') {
            return null;
        }

        return self::parseDecimal($value);
    }

    public static function defaultCourseSemester(?int $month = null): string
    {
        $month ??= (int) now()->month;

        return $month <= 6 ? '1' : '2';
    }

    public static function getBillingYear(Request $request): int
    {
        if (isset($request->billing_year)) {
            session(['billing_year' => (int) $request->billing_year]);
        }

        $billingYear = session('billing_year');
        if (! isset($billingYear)) {
            $billingYear = (int) now()->format('Y');
            session(['billing_year' => $billingYear]);
        }

        return (int) $billingYear;
    }

    public static function getCurrentSemester(Request $request)
    {
        if (isset($request->current_semester)) {
            $current_semester = $request->current_semester;
            session(['current_semester' => $current_semester]);
        } else {
            $current_semester = session('current_semester');
            if (! isset($current_semester)) {
                $current_semester = 'all';
            }
        }

        return $current_semester;
    }

    public static function getMonthNames()
    {
        $months = [];
        for ($m = 1; $m <= 12; $m++) {
            $months[] = ucfirst(Carbon::parse(mktime(0, 0, 0, $m, 1, date('Y')))->translatedFormat('F'));
        }

        return $months;
    }

    public static function sessionDurationHours($begin, $end): float
    {
        return intval((strtotime($end) - strtotime($begin)) / 60) / 60;
    }

    public static function parseSessionLengthHours(mixed $value): float
    {
        if (is_string($value)) {
            $value = str_replace(',', '.', trim($value));
        }

        if (! is_numeric($value)) {
            return 0.0;
        }

        return max(0.0, (float) $value);
    }

    public static function planningEndFromSessionLength(string $date, int|string $hour, int|string $minutes, mixed $sessionLength): Carbon
    {
        $begin = Carbon::createFromFormat(
            'Y-m-d H:i:s',
            sprintf('%s %02d:%02d:00', $date, (int) $hour, (int) $minutes)
        );

        $minutesToAdd = (int) round(self::parseSessionLengthHours($sessionLength) * 60);
        $minutesToAdd = (int) (round($minutesToAdd / 5) * 5);

        return $begin->copy()->addMinutes($minutesToAdd);
    }

    public static function billableMultiplier(float $billableRate, float $courseRate): float
    {
        $multiplier = $billableRate <= 0 ? 1.0 : $billableRate;

        // Calendar import stored the course rate in billable_rate by mistake.
        if ($multiplier > 1 && abs($multiplier - $courseRate) < 0.001) {
            return 1.0;
        }

        if ($multiplier > 1) {
            return $multiplier / 100;
        }

        return $multiplier;
    }

    public static function billingPeriodBounds(int $year, int $month): array
    {
        $startDate = trim((string) $year).'-'.substr('0'.trim((string) $month), -2).'-0 00:00:00';
        $nextMonth = $month + 1;
        $endYear = $year;

        if ($nextMonth > 12) {
            $nextMonth = 1;
            $endYear++;
        }

        $endDate = trim((string) $endYear).'-'.substr('0'.trim((string) $nextMonth), -2).'-0 00:00:00';

        return [$startDate, $endDate];
    }

    public static function planningGain($begin, $end, $rate, $billableRate): float
    {
        $rate = (float) $rate;

        return self::sessionDurationHours($begin, $end)
            * $rate
            * self::billableMultiplier((float) $billableRate, $rate);
    }

    public static function getBillingInformation($planning)
    {
        $current_school = '';
        $course_name = '';
        $course_id = 0;
        $course_hours = 0;
        $course_gain = 0;

        $monthly_hours = 0;
        $monthly_gain = 0;
        $schools = [];
        $schedules = [];

        foreach ($planning as $event) {
            // Collect Course entry
            if ($course_id != $event->course_id) {
                // New course, if it is not the first one, add the previous entry in the array
                if ($course_id != 0) {
                    $courses[$course_id] = [
                        'schedule' => $schedules,
                        'course_name' => $course_name,
                        'hours' => $course_hours,
                        'gain' => $course_gain,
                        'billable_rate' => $event->billable_rate,
                        'duration' => $event->session_length,
                    ];
                }
                // New course start
                $course_name = $event->course_name;
                $course_id = $event->course_id;
                $schedules = [];
                $course_hours = 0;
                $course_gain = 0;
            }

            if ($current_school != $event->school_name) {
                // New school, if it is not the first one, add the previous entry in the array
                if ($current_school != '') {
                    $schools[$current_school] = [
                        'courses' => $courses,
                        'school_id' => $school_id,
                        'hours' => $school_hours,
                        'gain' => $school_gain,
                    ];
                }
                // New school start
                $current_school = $event->school_name;
                $school_id = $event->school_id;
                $courses = [];
                $school_hours = 0;
                $school_gain = 0;
            }
            // Collect Schedule entry
            $duration = self::sessionDurationHours($event->begin, $event->end);
            $gain = self::planningGain($event->begin, $event->end, $event->rate, $event->billable_rate);

            $course_hours += $duration;
            $course_gain += $gain;

            $school_hours += $duration;
            $school_gain += $gain;

            $monthly_hours += $duration;
            $monthly_gain += $gain;

            // Add the schedule entry to the array
            $schedules[$event->planning_id] = [
                'group' => $event->group_name,
                'begin' => $event->begin,
                'end' => $event->end,
                'duration' => $duration,
                'billable_rate' => $event->billable_rate,
                'gain' => $gain,
                'gain_ttc' => round($gain * self::VAT_MULTIPLIER, 2),
                'bill' => $event->invoice_id,
            ];
        }

        $courses[$course_id] = [
            'schedule' => $schedules,
            'course_name' => $course_name,
            'hours' => $course_hours,
            'gain' => $course_gain,
            'duration' => $event->session_length,
        ];

        $schools[$current_school] = [
            'courses' => $courses,
            'school_id' => $school_id,
            'hours' => $school_hours,
            'gain' => $school_gain,
        ];

        return [$schools, $monthly_gain, $monthly_hours];
    }

    public static function getInvoiceDetails($school_id, $month, $year, $invoice_id, $store = false, $course_id = null)
    {
        $start_date = trim($year).'-'.substr('0'.trim($month), -2).'-0 00:00:00';
        $month++;
        $end_year = $year;

        if ($month == '13') {
            $month = '01';
            $end_year++;
        }

        $end_date = trim($end_year).'-'.substr('0'.trim($month), -2).'-0 00:00:00';

        $planning_list = Planning::getPlanningBySchoolAndDate($school_id, $start_date, $end_date, $course_id);

        $course_name = '';
        $group_name = '';
        $course_hours = 0;
        $course_gain = 0;
        $total_amount = 0;
        $items = [];
        $items_total = [];
        $first_course = true;
        $rate = 0;
        foreach ($planning_list as $planning_detail) {
            if ($course_name != $planning_detail['course_name']) {
                // When a new course is detected we write previous course details and initialise counters
                if (! $first_course) {
                    // Skip first course to wait for planning data collection
                    array_unshift($items, [$course_name, '20%', $rate, $course_hours, '', 'T']);
                    $items_total = array_merge($items_total, $items);
                    $items = [];
                    $total_amount += $course_gain;
                    $course_hours = 0;
                    $course_gain = 0;
                }
                $first_course = false;
                $course_name = $planning_detail['course_name'];
                $rate = $planning_detail['rate'];
                $group_name = '';
            }
            if ($group_name != $planning_detail['group_name']) {
                $group_name = $planning_detail['group_name'];
                array_push($items, [__('messages.invoice_line_group', ['name' => $group_name]), '', '', '', '', 'S']);
            }
            // Get planning details
            $planning = Planning::find($planning_detail['id']);
            $duration = self::sessionDurationHours($planning->begin, $planning->end);
            $billable_rate = self::billableMultiplier((float) $planning->billable_rate, (float) $rate);
            $duration = $duration * $billable_rate;
            $gain = $duration * $rate;
            $course_hours += $duration;
            $course_gain += $gain;
            array_push($items, [' - '.date('d/m/Y H:i', strtotime($planning->begin)).' - '.date('H:i', strtotime($planning->end)), '', '', $duration, $billable_rate, 'N']);
            if ($store) {
                $planning->invoice_id = $invoice_id;
                $planning->update();
            }
        }

        // Loop ended, we write current course details at top of current items list
        if (count($planning_list) > 0) {
            array_unshift($items, [$course_name, '20%', $rate, $course_hours, '', 'T']);
            $items_total = array_merge($items_total, $items);
            $total_amount += $course_gain;
        }

        $total_amount = round($total_amount, 2);

        return [$items_total, $total_amount];
    }
}
