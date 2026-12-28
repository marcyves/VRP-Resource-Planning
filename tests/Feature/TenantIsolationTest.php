<?php

namespace Tests\Feature;

use App\Enums\ElectronicInvoiceStatus;
use App\Models\CalendarSource;
use App\Models\Company;
use App\Models\Course;
use App\Models\Document;
use App\Models\Group;
use App\Models\Invoice;
use App\Models\Planning;
use App\Models\Program;
use App\Models\School;
use App\Models\Status;
use App\Models\User;
use App\Support\SafeRemoteUrl;
use Database\Seeders\StatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(StatusSeeder::class);
        $this->withoutVite();
    }

    public function test_school_of_another_company_is_not_visible_editable_or_deletable(): void
    {
        [$user] = $this->makeTenant();
        [, $otherSchool] = $this->makeTenant();

        $this->actingAs($user)->get(route('school.show', $otherSchool))->assertNotFound();
        $this->actingAs($user)->get(route('school.edit', $otherSchool->id))->assertNotFound();
        $this->actingAs($user)->put(route('school.update', $otherSchool->id), [
            'name' => 'Hijacked',
        ])->assertNotFound();
        $this->actingAs($user)->delete(route('school.destroy', $otherSchool))->assertNotFound();

        $this->assertDatabaseHas('schools', ['id' => $otherSchool->id]);
        $this->assertNotSame('Hijacked', $otherSchool->fresh()->name);
    }

    public function test_planning_of_another_company_cannot_be_edited_updated_duplicated_or_deleted(): void
    {
        [$user, $school, $course, $group] = $this->makeTenant();
        [, , $otherCourse, $otherGroup, $otherPlanning] = $this->makeTenant(withPlanning: true);

        $this->actingAs($user)->get(route('planning.edit', $otherPlanning->id))->assertNotFound();

        $this->actingAs($user)->put(route('planning.update', $otherPlanning->id), [
            'day' => 23, 'month' => 6, 'year' => 2026,
            'hour' => 14, 'minutes' => 0, 'end_hour' => 16, 'end_minutes' => 0,
            'group_id' => $group->id, 'course_id' => $course->id, 'billable_rate' => 100,
        ])->assertNotFound();

        $this->actingAs($user)->post(route('planning.duplicate', $otherPlanning->id), [
            'offset' => 'tomorrow',
        ])->assertNotFound();

        $this->actingAs($user)->delete(route('planning.delete', $otherPlanning->id))->assertNotFound();

        $this->assertDatabaseHas('plannings', ['id' => $otherPlanning->id]);
        $this->assertSame($otherCourse->id, $otherPlanning->fresh()->course_id);
        $this->assertSame($otherGroup->id, $otherPlanning->fresh()->group_id);
        $this->assertNotNull($school);
    }

    public function test_planning_update_rejects_course_and_group_of_another_company(): void
    {
        [$user, , , , $planning] = $this->makeTenant(withPlanning: true);
        [, , $otherCourse, $otherGroup] = $this->makeTenant();

        $this->actingAs($user)->put(route('planning.update', $planning->id), [
            'day' => 23, 'month' => 6, 'year' => 2026,
            'hour' => 14, 'minutes' => 0, 'end_hour' => 16, 'end_minutes' => 0,
            'group_id' => $otherGroup->id, 'course_id' => $otherCourse->id, 'billable_rate' => 100,
        ])->assertNotFound();
    }

    public function test_document_of_another_company_cannot_be_read_or_deleted_and_uploads_are_private(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        [$user, $school] = $this->makeTenant();
        [, $otherSchool] = $this->makeTenant();

        $otherDocument = Document::create([
            'description' => 'Secret',
            'file_name' => 'secret.pdf',
            'year' => '2026',
            'school_id' => $otherSchool->id,
        ]);
        Storage::disk('local')->put('data_store/secret.pdf', 'secret');

        $this->actingAs($user)->get(route('documents.show', $otherDocument->id))->assertNotFound();
        $this->actingAs($user)->delete(route('documents.destroy', $otherDocument->id))->assertNotFound();
        $this->assertDatabaseHas('documents', ['id' => $otherDocument->id]);

        $this->actingAs($user)->post(route('document.store', $otherSchool->id), [
            'description' => 'Intrusion',
            'year' => 2026,
            'document' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf'),
        ])->assertNotFound();

        $this->actingAs($user)->post(route('document.store', $school->id), [
            'description' => 'Mine',
            'year' => 2026,
            'document' => UploadedFile::fake()->create('mine.pdf', 10, 'application/pdf'),
        ])->assertRedirect();

        $document = Document::where('description', 'Mine')->firstOrFail();
        $this->assertNotSame('mine.pdf', $document->file_name);
        Storage::disk('local')->assertExists('data_store/'.$document->file_name);
        Storage::disk('public')->assertMissing('data_store/'.$document->file_name);
    }

    public function test_calendar_source_of_another_company_is_hidden_and_cannot_be_deleted(): void
    {
        [$user] = $this->makeTenant();
        [, $otherSchool] = $this->makeTenant();

        $source = CalendarSource::create([
            'school_id' => $otherSchool->id,
            'filename' => 'other.ics',
            'storage_path' => 'calendars/other.ics',
        ]);

        $this->actingAs($user)->get(route('calendar.index'))
            ->assertOk()
            ->assertDontSee('other.ics', false);

        $this->actingAs($user)->delete(route('calendar.destroy', $source->id))->assertNotFound();
        $this->actingAs($user)->post(route('calendar.reimport', $source->id))->assertNotFound();
        $this->assertDatabaseHas('calendar_sources', ['id' => $source->id]);
    }

    public function test_invoice_paid_toggle_requires_post_and_same_company(): void
    {
        [$user] = $this->makeTenant();
        [$otherUser, $otherSchool] = $this->makeTenant();

        $invoice = Invoice::create([
            'id' => '9001',
            'description' => 'Other invoice',
            'bill_date' => now()->toDateString(),
            'amount' => 120,
            'paid_at' => null,
            'company_id' => $otherUser->company_id,
            'school_id' => $otherSchool->id,
            'electronic_invoice_status' => ElectronicInvoiceStatus::Ready,
        ]);

        $this->actingAs($user)->get('/invoice/payed/'.$invoice->id)->assertMethodNotAllowed();
        $this->actingAs($user)->post(route('invoice.payed', $invoice->id))->assertNotFound();
        $this->assertNull($invoice->fresh()->paid_at);
    }

    public function test_reader_cannot_write_business_data_but_can_navigate(): void
    {
        [$admin, $school] = $this->makeTenant();
        $reader = User::factory()->create([
            'company_id' => $admin->company_id,
            'status_id' => Status::READER,
            'mode' => 'Browse',
        ]);

        $this->actingAs($reader)->post(route('school.store'), [
            'name' => 'Reader school',
        ])->assertForbidden();

        $this->actingAs($reader)->delete(route('school.destroy', $school))->assertForbidden();
        $this->assertDatabaseHas('schools', ['id' => $school->id]);
        $this->assertDatabaseMissing('schools', ['name' => 'Reader school']);

        // Navigation-state POSTs stay available to readers.
        $this->actingAs($reader)->post(route('planning.selectSchool'), [
            'school_id' => $school->id,
        ])->assertRedirect();
    }

    public function test_user_cannot_promote_themselves_through_the_profile_form(): void
    {
        [$admin] = $this->makeTenant();
        $reader = User::factory()->create([
            'company_id' => $admin->company_id,
            'status_id' => Status::READER,
            'mode' => 'Browse',
        ]);

        $this->actingAs($reader)->patch(route('profile.update'), [
            'name' => $reader->name,
            'email' => $reader->email,
            'status_id' => Status::SUPER_ADMIN,
            'company_id' => null,
        ])->assertRedirect();

        $reader->refresh();
        $this->assertSame(Status::READER, (int) $reader->status_id);
        $this->assertSame($admin->company_id, $reader->company_id);
    }

    public function test_safe_remote_url_blocks_private_and_local_targets(): void
    {
        $this->assertFalse(SafeRemoteUrl::isSafe('http://127.0.0.1/calendar.ics'));
        $this->assertFalse(SafeRemoteUrl::isSafe('http://10.0.0.5/calendar.ics'));
        $this->assertFalse(SafeRemoteUrl::isSafe('http://169.254.169.254/latest/meta-data'));
        $this->assertFalse(SafeRemoteUrl::isSafe('https://localhost/calendar.ics'));
        $this->assertFalse(SafeRemoteUrl::isSafe('file:///etc/passwd'));
        $this->assertFalse(SafeRemoteUrl::isSafe('https://user:pass@8.8.8.8/calendar.ics'));
        $this->assertFalse(SafeRemoteUrl::isSafe('https://8.8.8.8:8443/calendar.ics'));
        $this->assertTrue(SafeRemoteUrl::isSafe('https://8.8.8.8/calendar.ics'));
    }

    /**
     * @return array{0: User, 1: School, 2: Course, 3: Group, 4: Planning|null}
     */
    private function makeTenant(bool $withPlanning = false): array
    {
        $company = Company::factory()->create();
        $user = User::factory()->create([
            'company_id' => $company->id,
            'status_id' => Status::ADMIN,
            'mode' => 'Edit',
        ]);
        $school = School::create([
            'name' => 'School '.$company->id,
            'company_id' => $company->id,
        ]);
        $program = Program::factory()->create(['company_id' => $company->id]);
        $course = Course::factory()->create([
            'school_id' => $school->id,
            'program_id' => $program->id,
            'name' => 'Course '.$company->id,
            'short_name' => 'C'.$company->id,
        ]);
        $group = Group::create([
            'name' => 'Group '.$company->id,
            'short_name' => 'G'.$company->id,
            'company_id' => $company->id,
            'size' => 10,
            'active' => true,
            'year' => 2026,
        ]);

        $planning = $withPlanning ? Planning::create([
            'begin' => '2026-06-22 10:00:00',
            'end' => '2026-06-22 12:00:00',
            'location' => 'na',
            'group_id' => $group->id,
            'course_id' => $course->id,
            'billable_rate' => 100,
        ]) : null;

        return [$user, $school, $course, $group, $planning];
    }
}
