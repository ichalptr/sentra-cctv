<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\CctvStorage;
use App\Support\StorageCapacity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StorageCapacityTest extends TestCase
{
    use RefreshDatabase;

    private ?string $fixtureRoot = null;

    private function storageFixture(): CctvStorage
    {
        $this->freezeTime();
        $this->fixtureRoot = storage_path('framework/testing/capacity-'.Str::uuid());
        File::makeDirectory($this->fixtureRoot.'/source', 0770, true);
        File::makeDirectory($this->fixtureRoot.'/destination/sentra-videos', 0770, true);
        $storage = app(CctvStorage::class);
        $storage->saveSetting('storage_setup', array_replace($storage->settings(), [
            'configured' => true, 'source' => 'folder', 'destination' => 'folder',
            'source_path' => realpath($this->fixtureRoot.'/source'),
            'destination_path' => realpath($this->fixtureRoot.'/destination'),
        ]));

        return $storage;
    }

    private function sourceFile(string $name = 'camera.mp4'): string
    {
        $path = $this->fixtureRoot.'/source/'.$name;
        file_put_contents($path, str_repeat('recording', 16));
        touch($path, 946684800);

        return realpath($path);
    }

    private function diskReadings(?array ...$readings): void
    {
        $this->partialMock(StorageCapacity::class)->shouldReceive('measure')->times(count($readings))->andReturn(...$readings);
    }

    protected function tearDown(): void
    {
        if ($this->fixtureRoot !== null) {
            $root = realpath($this->fixtureRoot);
            $parent = realpath(storage_path('framework/testing'));
            if ($root && $parent && dirname($root) === $parent && str_starts_with(basename($root), 'capacity-')) {
                File::deleteDirectory($root);
            }
        }
        parent::tearDown();
    }

    public function test_estimate_reserves_space_and_excludes_protected_evidence(): void
    {
        $report = app(StorageCapacity::class)->report(['total' => 4e12, 'free' => 3e12], [
            'configured' => true, 'retention' => 30, 'daily_gb' => 400,
        ], 800000000000, 200000000000);

        $this->assertSame(8, $report['estimatedDays']);
        $this->assertSame(200000000000.0, $report['reserveBytes']);
        $this->assertSame(8600000000000.0, $report['shortfallBytes']);
        $this->assertSame('insufficient', $report['status']);
    }

    public function test_allocation_and_reserve_deficit_bound_reusable_space(): void
    {
        $meter = app(StorageCapacity::class);
        $settings = ['configured' => true, 'retention' => 7, 'daily_gb' => 1, 'allocation_gb' => 10];
        $report = $meter->report(['total' => 100e9, 'free' => 40e9], $settings, 8_000_000_000, 3_000_000_000);
        $this->assertSame(2000000000.0, $report['availableBytes']);
        $this->assertSame(7, $report['estimatedDays']);
        $this->assertSame('estimated', $report['status']);
        $report = $meter->report(['total' => 100e9, 'free' => 1e9], $settings, 8_000_000_000, 3_000_000_000);
        $this->assertSame(0, $report['availableBytes']);
        $this->assertSame(1, $report['estimatedDays']);
        $this->assertSame('full', $report['status']);
    }

    public function test_missing_daily_input_or_disk_reading_never_invents_retention(): void
    {
        $settings = ['configured' => true, 'retention' => 30];
        $meter = app(StorageCapacity::class);
        $known = $meter->report(['total' => 10e9, 'free' => 5e9], $settings);
        $this->assertSame('unestimated', $known['status']);
        $this->assertNull($known['estimatedDays']);
        $this->assertSame(1000000000.0, $known['reserveBytes']);
        $unknown = $meter->report(null, $settings);
        $this->assertSame('unknown', $unknown['status']);
        $this->assertNull($unknown['availableBytes']);
        $this->assertNull($unknown['estimatedDays']);
    }

    public static function blockedDisks(): array
    {
        return ['unreadable' => [null], 'reserve exhausted' => [['total' => 10e9, 'free' => 1e9]]];
    }

    #[DataProvider('blockedDisks')]
    public function test_backup_is_blocked_without_safe_space_and_preserves_source(?array $disk): void
    {
        $storage = $this->storageFixture();
        $source = $this->sourceFile();
        $hash = hash_file('sha256', $source);
        $this->diskReadings($disk);

        $report = $storage->run();

        $this->assertSame('blocked', $report['status']);
        $this->assertSame(0, $report['copied']);
        $this->assertDatabaseCount('video_archives', 0);
        $this->assertSame($hash, hash_file('sha256', $source));
        $this->assertSame([], File::files($this->fixtureRoot.'/destination/sentra-videos'));
        $this->assertSame(30, $storage->settings()['retention']);
    }

    public function test_capacity_is_rechecked_before_each_copy_and_successful_copy_is_verified(): void
    {
        $storage = $this->storageFixture();
        $this->sourceFile('one.mp4');
        $this->sourceFile('two.mp4');
        $this->diskReadings(['total' => 10e9, 'free' => 5e9], ['total' => 10e9, 'free' => 1e9]);

        $report = $storage->run();

        $this->assertSame('blocked', $report['status']);
        $this->assertSame(1, $report['copied']);
        $this->assertDatabaseCount('video_archives', 1);
        $archive = DB::table('video_archives')->first();
        $this->assertSame(hash_file('sha256', $archive->source_path), hash_file('sha256', $storage->path($archive)));
        $this->assertNotNull($archive->verified_at);
    }

    public function test_allocation_blocks_copy_even_when_disk_has_room(): void
    {
        $storage = $this->storageFixture();
        $source = $this->sourceFile();
        file_put_contents($source, str_repeat('a', 2000000));
        touch($source, 946684800);
        $storage->saveSetting('storage_setup', array_replace($storage->settings(), ['allocation_gb' => 0.001]));
        $this->diskReadings(['total' => 10e9, 'free' => 5e9]);
        $this->assertSame('blocked', $storage->run()['status']);
        $this->assertDatabaseCount('video_archives', 0);
    }

    public function test_repair_requires_space_for_entire_temporary_copy(): void
    {
        $storage = $this->storageFixture();
        $this->sourceFile();
        $this->diskReadings(['total' => 10e9, 'free' => 5e9], ['total' => 10e9, 'free' => 1e9 + 50]);
        $this->assertSame('success', $storage->run()['status']);
        $archive = DB::table('video_archives')->first();
        file_put_contents($storage->path($archive), 'damaged');

        $report = $storage->run();

        $this->assertSame('blocked', $report['status']);
        $this->assertSame('damaged', file_get_contents($storage->path($archive)));
        $this->assertCount(1, File::files($this->fixtureRoot.'/destination/sentra-videos'));
    }

    public function test_expiry_preserves_incident_evidence_and_nonexpired_copies_when_full(): void
    {
        $storage = $this->storageFixture();
        $this->sourceFile('old.mp4');
        $this->sourceFile('evidence.mp4');
        $this->sourceFile('recent.mp4');
        $this->diskReadings(...array_fill(0, 3, ['total' => 10e9, 'free' => 5e9]));
        $this->assertSame(3, $storage->run()['copied']);
        $old = DB::table('video_archives')->where('file_name', 'old.mp4')->first();
        $evidence = DB::table('video_archives')->where('file_name', 'evidence.mp4')->first();
        DB::table('video_archives')->whereIn('id', [$old->id, $evidence->id])->update(['created_at' => now()->subDays(40)]);
        $user = User::factory()->create();
        DB::table('incidents')->insert(['user_id' => $user->id, 'camera_key' => 'CAM-01', 'title' => 'Evidence test', 'date' => now()->toDateString(), 'record_key' => $evidence->record_key]);
        $this->sourceFile('new.mp4');
        $this->diskReadings(['total' => 10e9, 'free' => 1e9]);

        $report = $storage->run();

        $this->assertSame('blocked', $report['status']);
        $this->assertSame(1, $report['expired']);
        $this->assertFileDoesNotExist($storage->path($old));
        $this->assertFileExists($storage->path($evidence));
        $this->assertDatabaseHas('video_archives', ['id' => $evidence->id, 'expired_at' => null]);
        $this->assertDatabaseHas('video_archives', ['file_name' => 'recent.mp4', 'expired_at' => null]);
        $this->assertCount(4, File::files($this->fixtureRoot.'/source'));
    }

    public function test_report_counts_actual_files_on_current_destination_only(): void
    {
        $storage = $this->storageFixture();
        $source = $this->sourceFile();
        $this->diskReadings(['total' => 10e9, 'free' => 5e9], ['total' => 10e9, 'free' => 5e9], ['total' => 10e9, 'free' => 5e9]);
        $storage->run();
        $archive = DB::table('video_archives')->first();
        DB::table('video_archives')->where('id', $archive->id)->update(['bytes' => 9000000000]);
        $this->assertSame(filesize($source), $storage->capacity()['managedBytes']);
        File::makeDirectory($this->fixtureRoot.'/other');
        $storage->saveSetting('storage_setup', array_replace($storage->settings(), ['destination_path' => realpath($this->fixtureRoot.'/other')]));
        $this->assertSame(0, $storage->capacity()['managedBytes']);
        $this->assertFileExists($storage->path($archive));
    }

    public function test_status_excludes_protected_bytes_from_reusable_allocation(): void
    {
        $storage = $this->storageFixture();
        $this->sourceFile();
        $this->diskReadings(['total' => 10e9, 'free' => 5e9], ['total' => 10e9, 'free' => 5e9]);
        $storage->run();
        $archive = DB::table('video_archives')->first();
        $user = User::factory()->create(['role' => 'admin']);
        DB::table('incidents')->insert(['user_id' => $user->id, 'camera_key' => 'CAM-01', 'title' => 'Protected capacity', 'date' => now()->toDateString(), 'record_key' => $archive->record_key]);
        $storage->saveSetting('storage_setup', array_replace($storage->settings(), ['allocation_gb' => 0.001, 'daily_gb' => 0.001]));

        $this->actingAs($user)->getJson('/api/storage')->assertOk()
            ->assertJsonPath('capacity.protectedBytes', 144)
            ->assertJsonPath('capacity.budgetBytes', 999856)
            ->assertJsonPath('capacity.estimatedDays', 0);
    }

    public function test_backup_endpoint_reports_unknown_capacity_without_copying(): void
    {
        $this->storageFixture();
        $this->sourceFile();
        $this->diskReadings(null, null);
        $this->actingAs(User::factory()->create(['role' => 'admin']))->postJson('/api/storage/run')->assertOk()
            ->assertJsonPath('report.status', 'blocked')->assertJsonPath('storage.capacity.status', 'unknown');
        $this->assertDatabaseCount('video_archives', 0);
    }

    public function test_shorter_retention_requires_explicit_confirmation_before_saving(): void
    {
        $storage = $this->storageFixture();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $data = array_replace($storage->settings(), ['retention' => 7, 'daily_gb' => 10, 'allocation_gb' => 100]);
        $this->putJson('/api/storage', $data)->assertUnprocessable()->assertJsonValidationErrors('confirm_retention_reduction');
        $this->assertSame(30, $storage->settings()['retention']);
        $this->diskReadings(['total' => 10e9, 'free' => 5e9]);
        $this->putJson('/api/storage', $data + ['confirm_retention_reduction' => true])->assertOk()->assertJsonPath('settings.retention', 7)->assertJsonPath('capacity.status', 'insufficient');
        $this->assertSame(7, $storage->settings()['retention']);
        $this->assertArrayNotHasKey('confirm_retention_reduction', $storage->settings());
    }

    public function test_invalid_capacity_inputs_return_422_and_preserve_settings(): void
    {
        $storage = $this->storageFixture();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->putJson('/api/storage', array_replace($storage->settings(), ['daily_gb' => -1, 'allocation_gb' => 0]))
            ->assertUnprocessable()->assertJsonValidationErrors(['daily_gb', 'allocation_gb']);
        $this->assertNull($storage->settings()['daily_gb']);
        $this->assertNull($storage->settings()['allocation_gb']);
    }

    public function test_longer_retention_and_optional_empty_estimates_can_be_saved(): void
    {
        $storage = $this->storageFixture();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->diskReadings(['total' => 10e9, 'free' => 5e9]);
        $this->putJson('/api/storage', array_replace($storage->settings(), ['retention' => 60, 'daily_gb' => '', 'allocation_gb' => '']))
            ->assertOk()->assertJsonPath('capacity.status', 'unestimated')->assertJsonPath('capacity.estimatedDays', null);

        $this->assertSame(60, $storage->settings()['retention']);
    }
}
