<?php

declare(strict_types=1);

use App\Actions\Notes\RecordNoteReminder;
use App\Actions\Notes\SavePersonalNote;
use App\Models\Operational\NotificationEvent;
use App\Models\Operational\PersonalNote;
use App\Models\Primary\Role;
use App\Models\Primary\TenantSetting;
use App\Services\Database\TenantConnectionManager;
use App\Services\Notifications\InboxPublisher;
use App\Services\Notifications\NotificationInbox;
use App\Services\Tenancy\OperationalDatabaseContext;
use App\Services\Tenancy\TenantContext;
use Database\Seeders\Primary\RbacSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->tenant = create_tenant_with_domain('notes.localhost');
    create_tenant_primary_database($this->tenant);
    $this->seed(RbacSeeder::class);
    $this->database = create_operational_database($this->tenant);
    $this->tenant->promoteDefaultOperationalDatabase($this->database);
    $this->owner = create_tenant_user('owner@notes.test');
    $this->other = create_tenant_user('admin@notes.test');
    $this->other->roles()->attach(Role::where('name', 'admin')->sole());
    grant_operational_database_access($this->owner, $this->database);
    grant_operational_database_access($this->other, $this->database);
    $this->openNotesContext = function (): void {
        app(TenantContext::class)->setTenant($this->tenant);
        app(TenantConnectionManager::class)->initializeTenant($this->tenant);
        app(TenantConnectionManager::class)->initialize($this->database);
        app(OperationalDatabaseContext::class)->setOperationalDatabase($this->database);
    };
    ($this->openNotesContext)();
    TenantSetting::updateOrCreate(['key' => 'timezone'], ['value' => 'Asia/Damascus']);
    $this->travelTo(now()->setTimezone('UTC')->setDate(2026, 11, 26)->setTime(10, 0));
});

afterEach(function () {
    $this->travelBack();
});

it('renders the notes modal on the dashboard without opening an operational connection', function () {
    app(OperationalDatabaseContext::class)->clear();
    app(TenantConnectionManager::class)->reset(App\Enums\DatabaseType::OPERATIONAL);
    $this->actingAs($this->owner, 'tenant')->get('http://notes.localhost/dashboard?note=01m8bea2rrnmdppvdzg71ge87b')
        ->assertOk()->assertSee('personalNotes(', false)->assertSee('open-personal-notes', false)->assertSee('name="csrf-token"', false);
});

it('keeps personal notes private even from administrators and redacts the shared audit', function () {
    $url = 'http://notes.localhost/notes';
    $this->actingAs($this->owner, 'tenant')->get('http://notes.localhost/dashboard')->assertOk()->assertSee('open-personal-notes', false);
    $this->postJson($url, ['operation' => 'save', 'name' => 'Test note', 'description' => 'Private text <script>alert(1)</script>', 'reminder_date' => '2026-11-26', 'created_by_user_id' => $this->other->id])
        ->assertOk()->assertJsonPath('record.name', 'Test note');
    ($this->openNotesContext)();
    $note = PersonalNote::sole();
    expect($note->created_by_user_id)->toBe($this->owner->id);
    $audit = App\Models\Primary\ActivityLog::where('actionable_type', PersonalNote::class)->sole();
    expect($audit->new_values)->not->toHaveKeys(['name', 'description', 'reminder_date']);
    $this->getJson($url.'/'.$note->id)->assertOk()->assertJsonPath('record.description', 'Private text <script>alert(1)</script>');
    $this->actingAs($this->other, 'tenant')->getJson($url)->assertOk()->assertJsonCount(0, 'records.data');
    $this->getJson($url.'/'.$note->id)->assertNotFound();
    $this->putJson($url.'/'.$note->id, ['operation' => 'cancel', 'version' => $note->version])->assertNotFound();
});

it('catches up missed dates once, targets only the owner, and supports personal read state', function () {
    $save = app(SavePersonalNote::class);
    $note = $save->handle($this->owner, ['operation' => 'save', 'name' => 'Test note', 'description' => 'Overdue', 'reminder_date' => '2026-10-01']);
    $save->handle($this->owner, ['operation' => 'save', 'name' => 'Test note', 'description' => 'Future', 'reminder_date' => '2026-12-01']);
    $remind = app(RecordNoteReminder::class);
    $remind->handle($note->id);
    $remind->handle($note->id);
    $publisher = app(InboxPublisher::class);
    $publisher->deliver(NotificationEvent::sole()->id, $this->tenant->id, $this->database->id);
    $inbox = app(NotificationInbox::class);
    expect(NotificationEvent::count())->toBe(1)->and($inbox->count($this->owner))->toBe(1)->and($inbox->count($this->other))->toBe(0);
    $item = $inbox->index($this->owner)['notifications']->items()[0];
    expect($item['kind'])->toBe('note.reminder')->and($item['url'])->toBe('/notes/'.$note->id)
        ->and($inbox->index($this->owner, audience: 'customer')['notifications']->total())->toBe(0)
        ->and($inbox->index($this->owner, audience: 'staff')['notifications']->total())->toBe(1);
    expect(fn () => $inbox->read($this->other, $item['id']))->toThrow(Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
    $inbox->read($this->owner, $item['id']);
    expect($inbox->count($this->owner))->toBe(0);
});

it('reschedules reminders without reusing stale events and does not repeat on text edits', function () {
    $save = app(SavePersonalNote::class);
    $note = $save->handle($this->owner, ['operation' => 'save', 'name' => 'Test note', 'description' => 'Original', 'reminder_date' => '2026-11-26']);
    app(RecordNoteReminder::class)->handle($note->id);
    $note = $save->handle($this->owner, ['operation' => 'save', 'name' => 'Test note', 'description' => 'Edited', 'reminder_date' => '2026-11-26', 'version' => $note->fresh()->version], $note->id);
    app(RecordNoteReminder::class)->handle($note->id);
    expect(NotificationEvent::count())->toBe(1);
    $note = $save->handle($this->owner, ['operation' => 'save', 'name' => 'Test note', 'description' => 'Edited', 'reminder_date' => '2026-11-27', 'version' => $note->version], $note->id);
    expect(app(NotificationInbox::class)->count($this->owner))->toBe(0);
    $this->travelTo(now()->addDay());
    app(RecordNoteReminder::class)->handle($note->id);
    app(RecordNoteReminder::class)->handle($note->id);
    expect(NotificationEvent::count())->toBe(2)->and(app(NotificationInbox::class)->count($this->owner))->toBe(1);
});

it('suppresses delayed delivery after cancellation or completion', function (string $operation) {
    Illuminate\Support\Facades\Queue::fake();
    $channel = Mockery::mock(App\Services\Notifications\DatabaseInboxChannel::class);
    $channel->shouldReceive('deliver')->once()->andThrow(new RuntimeException('Temporary delivery failure'));
    $this->instance(App\Services\Notifications\DatabaseInboxChannel::class, $channel);
    $note = app(SavePersonalNote::class)->handle($this->owner, ['operation' => 'save', 'name' => 'Test note', 'description' => 'Private', 'reminder_date' => '2026-11-26']);
    app(RecordNoteReminder::class)->handle($note->id);
    Illuminate\Support\Facades\Queue::assertPushed(App\Jobs\DeliverInboxEvent::class);
    $this->app->forgetInstance(App\Services\Notifications\DatabaseInboxChannel::class);
    app(SavePersonalNote::class)->handle($this->owner, ['operation' => $operation, 'version' => $note->fresh()->version], $note->id);
    app(InboxPublisher::class)->deliver(NotificationEvent::sole()->id, $this->tenant->id, $this->database->id);
    expect(DB::connection('operational')->table('inbox_notifications')->count())->toBe(0);
    expect(fn () => app(SavePersonalNote::class)->handle($this->owner, ['operation' => 'save', 'name' => 'Test note', 'description' => 'Reopen', 'reminder_date' => '2026-11-26', 'version' => $note->fresh()->version], $note->id))
        ->toThrow(Illuminate\Validation\ValidationException::class);
})->with(['cancel', 'complete']);

it('suppresses an old pending event after the date changes and retries the new one only once', function () {
    Illuminate\Support\Facades\Queue::fake();
    $channel = Mockery::mock(App\Services\Notifications\DatabaseInboxChannel::class);
    $channel->shouldReceive('deliver')->once()->andThrow(new RuntimeException('Temporary delivery failure'));
    $this->instance(App\Services\Notifications\DatabaseInboxChannel::class, $channel);
    $note = app(SavePersonalNote::class)->handle($this->owner, ['operation' => 'save', 'name' => 'Test note', 'description' => 'Reminder', 'reminder_date' => '2026-11-26']);
    app(RecordNoteReminder::class)->handle($note->id);
    $oldEvent = NotificationEvent::sole();
    $this->app->forgetInstance(App\Services\Notifications\DatabaseInboxChannel::class);
    app(SavePersonalNote::class)->handle($this->owner, ['operation' => 'save', 'name' => 'Test note', 'description' => 'New date', 'reminder_date' => '2026-11-27', 'version' => $note->fresh()->version], $note->id);
    app(InboxPublisher::class)->deliver($oldEvent->id, $this->tenant->id, $this->database->id);
    expect(app(NotificationInbox::class)->count($this->owner))->toBe(0);
    $this->travelTo(now()->addDay());
    app(RecordNoteReminder::class)->handle($note->id);
    app(RecordNoteReminder::class)->handle($note->id);
    expect(app(NotificationInbox::class)->count($this->owner))->toBe(1)->and(NotificationEvent::count())->toBe(2);
});

it('uses the workspace calendar day and clears command tenancy context', function () {
    $this->travelTo(Illuminate\Support\Carbon::parse('2026-11-25 21:30:00', 'UTC'));
    $note = app(SavePersonalNote::class)->handle($this->owner, ['operation' => 'save', 'name' => 'Test note', 'description' => 'Local midnight', 'reminder_date' => '2026-11-26']);
    $this->artisan('notes:remind', ['--tenant' => $this->tenant->id, '--database' => $this->database->id])->assertSuccessful();
    expect(tenant())->toBeNull()->and(operationalDatabase())->toBeNull();
    ($this->openNotesContext)();
    expect(app(NotificationInbox::class)->count($this->owner))->toBe(1);
    $this->artisan('notes:remind', ['--tenant' => $this->tenant->id])->assertSuccessful();
    ($this->openNotesContext)();
    expect(NotificationEvent::count())->toBe(1);
});

it('enforces version checks and rolls back a reminder with its source transaction', function () {
    $save = app(SavePersonalNote::class);
    $note = $save->handle($this->owner, ['operation' => 'save', 'name' => 'Test note', 'description' => 'Note', 'reminder_date' => '2026-11-26']);
    $save->handle($this->owner, ['operation' => 'save', 'name' => 'Test note', 'description' => 'New', 'reminder_date' => '2026-11-26', 'version' => $note->version], $note->id);
    expect(fn () => $save->handle($this->owner, ['operation' => 'cancel', 'version' => $note->version], $note->id))->toThrow(App\Exceptions\StaleRecordException::class);
    expect(fn () => DB::connection('operational')->transaction(function () use ($note): void {
        app(RecordNoteReminder::class)->handle($note->id);
        throw new RuntimeException('Rollback reminder');
    }))->toThrow(RuntimeException::class, 'Rollback reminder');
    expect(NotificationEvent::count())->toBe(0)->and((int) $note->fresh()->recorded_revision)->toBe(0)
        ->and(DB::connection('operational')->table('inbox_notifications')->count())->toBe(0);
});

it('does not deliver to inactive owners or owners without database access', function () {
    $note = app(SavePersonalNote::class)->handle($this->owner, ['operation' => 'save', 'name' => 'Test note', 'description' => 'Private', 'reminder_date' => '2026-11-26']);
    $this->owner->is_active = false;
    $this->owner->save();
    app(RecordNoteReminder::class)->handle($note->id);
    expect(NotificationEvent::count())->toBe(0);
    $this->owner->is_active = true;
    $this->owner->save();
    DB::connection('primary')->table('user_database_access')->where('user_id', $this->owner->id)->delete();
    app(RecordNoteReminder::class)->handle($note->id);
    expect(NotificationEvent::count())->toBe(0);
});

it('recovers a pending note event on the next scheduled scan without a worker', function () {
    Illuminate\Support\Facades\Queue::fake();
    $channel = Mockery::mock(App\Services\Notifications\DatabaseInboxChannel::class);
    $channel->shouldReceive('deliver')->once()->andThrow(new RuntimeException('Temporary delivery failure'));
    $this->instance(App\Services\Notifications\DatabaseInboxChannel::class, $channel);
    $note = app(SavePersonalNote::class)->handle($this->owner, ['operation' => 'save', 'name' => 'Test note', 'description' => 'Retry me', 'reminder_date' => '2026-11-26']);
    app(RecordNoteReminder::class)->handle($note->id);
    $this->app->forgetInstance(App\Services\Notifications\DatabaseInboxChannel::class);
    $this->artisan('notes:remind', ['--tenant' => $this->tenant->id])->assertSuccessful();
    ($this->openNotesContext)();
    expect(NotificationEvent::count())->toBe(1)->and(NotificationEvent::sole()->delivered_at)->not->toBeNull()
        ->and(app(NotificationInbox::class)->count($this->owner))->toBe(1);
});

it('isolates scheduler timezones and personal records between tenants and databases', function () {
    $this->travelTo(Illuminate\Support\Carbon::parse('2026-11-25 21:30:00', 'UTC'));
    $note = app(SavePersonalNote::class)->handle($this->owner, ['operation' => 'save', 'name' => 'Test note', 'description' => 'Damascus', 'reminder_date' => '2026-11-26']);
    $foreign = create_tenant_with_domain('other-notes.localhost');
    create_tenant_primary_database($foreign);
    $foreignDatabase = create_operational_database($foreign);
    $foreignOwner = create_tenant_user('utc@notes.test');
    grant_operational_database_access($foreignOwner, $foreignDatabase);
    app(TenantContext::class)->setTenant($foreign);
    app(OperationalDatabaseContext::class)->setOperationalDatabase($foreignDatabase);
    TenantSetting::updateOrCreate(['key' => 'timezone'], ['value' => 'UTC']);
    app(SavePersonalNote::class)->handle($foreignOwner, ['operation' => 'save', 'name' => 'Test note', 'description' => 'UTC tomorrow', 'reminder_date' => '2026-11-26']);
    expect(fn () => app(App\Services\Notes\PersonalNotes::class)->find($foreignOwner, $note->id))->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);
    $this->artisan('notes:remind')->assertSuccessful();
    expect(tenant())->toBeNull();
    app(TenantContext::class)->setTenant($foreign);
    app(TenantConnectionManager::class)->initializeTenant($foreign);
    app(TenantConnectionManager::class)->initialize($foreignDatabase);
    app(OperationalDatabaseContext::class)->setOperationalDatabase($foreignDatabase);
    expect(NotificationEvent::count())->toBe(0);
    ($this->openNotesContext)();
    expect(app(NotificationInbox::class)->count($this->owner))->toBe(1);
    $otherDatabase = create_operational_database($this->tenant, ['name' => 'Other notes']);
    grant_operational_database_access($this->owner, $otherDatabase);
    app(OperationalDatabaseContext::class)->setOperationalDatabase($otherDatabase);
    expect(fn () => app(App\Services\Notes\PersonalNotes::class)->find($this->owner, $note->id))->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);
});

it('reports an unmigrated database without breaking the global scheduler scan', function () {
    DB::connection('operational')->getSchemaBuilder()->drop('personal_notes');
    $this->artisan('notes:remind', ['--tenant' => $this->tenant->id])->assertFailed();
    expect(tenant())->toBeNull()->and(operationalDatabase())->toBeNull();
    $this->artisan('notes:remind')->assertSuccessful();
});

it('deletes only the owners note with a version check and suppresses its reminders', function () {
    $note = app(SavePersonalNote::class)->handle($this->owner, ['operation' => 'save', 'name' => 'Delete me', 'description' => 'Private', 'reminder_date' => '2026-11-26']);
    expect(fn () => app(SavePersonalNote::class)->handle($this->other, ['operation' => 'delete', 'version' => $note->version], $note->id))->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);
    app(RecordNoteReminder::class)->handle($note->id);
    expect(fn () => app(SavePersonalNote::class)->handle($this->owner, ['operation' => 'delete', 'version' => $note->version], $note->id))->toThrow(App\Exceptions\StaleRecordException::class);
    app(SavePersonalNote::class)->handle($this->owner, ['operation' => 'delete', 'version' => $note->fresh()->version], $note->id);
    expect(PersonalNote::count())->toBe(0)->and(PersonalNote::withTrashed()->sole()->trashed())->toBeTrue()
        ->and(app(NotificationInbox::class)->count($this->owner))->toBe(0);
});

it('counts all monthly notes independently of pagination and scopes the calendar to its owner', function () {
    foreach (range(1, 27) as $index) {
        app(SavePersonalNote::class)->handle($this->owner, ['operation' => 'save', 'name' => 'Note '.$index, 'description' => 'Description', 'reminder_date' => '2026-11-26']);
    }
    app(SavePersonalNote::class)->handle($this->other, ['operation' => 'save', 'name' => 'Other', 'description' => 'Private', 'reminder_date' => '2026-11-26']);
    $this->actingAs($this->owner, 'tenant')->getJson('http://notes.localhost/notes?month=2026-11&day=2026-11-26')->assertOk()
        ->assertJsonPath('calendar.2026-11-26', 27)->assertJsonPath('records.total', 27)->assertJsonCount(25, 'records.data');
    $this->getJson('http://notes.localhost/notes?month=2026-12')->assertOk()->assertJsonCount(0, 'calendar')->assertJsonPath('records.total', 0);
});
