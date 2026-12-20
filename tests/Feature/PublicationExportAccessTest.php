<?php

namespace Tests\Feature;

use App\Filament\Resources\Publications\Pages\ListPublications;
use App\Jobs\ExportPublicationsJob;
use App\Models\Publication;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Exporting publications is its own permission, and the file holds only what
 * the exporting user may see.
 *
 * Every teacher saw the Export button, because teachers hold ViewAny:Publication
 * for their own list, and the export ignored whose publications they were: the
 * file held every publication, incentive amounts and author emails included,
 * and sat on the public disk for anybody with the link.
 */
class PublicationExportAccessTest extends TestCase
{
    /** @var array<int, string> */
    private array $made = [];

    protected function tearDown(): void
    {
        foreach ($this->made as $path) {
            Storage::disk(ExportPublicationsJob::DISK)->delete($path);
        }

        parent::tearDown();
    }

    /**
     * A user with only the teacher role, who has publications of their own,
     * while there are others in the system they are not on.
     */
    protected function teacherWithPublications(): User
    {
        $user = User::role('teacher')
            ->whereHas('teacher.publications')
            ->get()
            ->first(fn (User $u): bool => $u->holdsOnlyTeacherRole());

        if (! $user) {
            $this->markTestSkipped('No teacher-only user with publications in this database.');
        }

        return $user;
    }

    /**
     * Run the export for a user and return the publication titles in the file.
     * Column A is a running number, not the ID, so the title is what
     * identifies a publication. One title per publication: rows for its other
     * authors are merged into the first.
     *
     * @return array<int, string>
     */
    protected function exportedTitles(User $user): array
    {
        $directory = ExportPublicationsJob::directoryFor($user);
        $before = Storage::disk(ExportPublicationsJob::DISK)->files($directory);

        (new ExportPublicationsJob($user))->handle();

        $new = array_values(array_diff(Storage::disk(ExportPublicationsJob::DISK)->files($directory), $before));
        $this->assertCount(1, $new, 'the export wrote one file, to the user\'s own folder');
        $this->made[] = $new[0];

        $sheet = IOFactory::load(Storage::disk(ExportPublicationsJob::DISK)->path($new[0]))->getActiveSheet();

        $titles = [];
        foreach ($sheet->getRowIterator(2) as $row) {
            $i = $row->getRowIndex();
            // A running number in A marks the first row of a publication.
            if (is_numeric($sheet->getCell('A' . $i)->getValue())) {
                $titles[] = (string) $sheet->getCell('B' . $i)->getValue();
            }
        }

        sort($titles);

        return $titles;
    }

    public function test_a_teacher_does_not_see_the_export_buttons(): void
    {
        $this->actingAs($this->teacherWithPublications());

        Livewire::test(ListPublications::class)
            ->assertActionHidden('export_all_background')
            ->assertActionHidden('export_authors_background');
    }

    public function test_an_administrator_sees_the_export_button(): void
    {
        $this->actingAs(User::role('super_admin')->firstOrFail());

        Livewire::test(ListPublications::class)
            ->assertActionVisible('export_all_background');
    }

    public function test_an_export_holds_only_the_publications_the_user_may_see(): void
    {
        $user = $this->teacherWithPublications();

        // Granted directly, so the scoping is what is being tested, not the button.
        $user->givePermissionTo(ExportPublicationsJob::PERMISSION);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $own = Publication::whereHas('teachers', fn ($q) => $q->where('teachers.id', $user->teacher->id))
            ->pluck('title')->map(fn ($t): string => (string) $t)->sort()->values()->all();

        $this->assertGreaterThan(count($own), Publication::count(), 'there are publications this teacher is not on');

        $this->assertSame($own, $this->exportedTitles($user));
    }

    public function test_the_job_writes_nothing_for_a_user_without_the_permission(): void
    {
        $user = $this->teacherWithPublications();
        $directory = ExportPublicationsJob::directoryFor($user);
        $before = Storage::disk(ExportPublicationsJob::DISK)->files($directory);

        (new ExportPublicationsJob($user))->handle();

        $this->assertSame($before, Storage::disk(ExportPublicationsJob::DISK)->files($directory));
    }

    public function test_only_the_owner_can_download_an_export(): void
    {
        $owner = User::role('super_admin')->firstOrFail();
        $directory = ExportPublicationsJob::directoryFor($owner);
        $path = $directory . '/publications_export_test_' . uniqid() . '.xlsx';
        Storage::disk(ExportPublicationsJob::DISK)->put($path, 'test');
        $this->made[] = $path;
        $url = route('exports.publications.download', ['file' => basename($path)]);

        $this->actingAs($owner)->get($url)->assertOk();

        // Another user who may export still cannot fetch somebody else's file.
        $other = User::role(['admin', 'research_team'])->where('id', '!=', $owner->id)->first();
        if ($other) {
            $this->actingAs($other)->get($url)->assertNotFound();
        }

        // A teacher without the permission is refused outright.
        $this->actingAs($this->teacherWithPublications())->get($url)->assertForbidden();

        // And the file is not on the public disk at all.
        $this->assertFalse(Storage::disk('public')->exists($path));
    }

    public function test_a_path_cannot_climb_out_of_the_users_folder(): void
    {
        $this->actingAs(User::role('super_admin')->firstOrFail())
            ->get('/admin/exports/publications/..%2F..%2F..%2F.env')
            ->assertNotFound();
    }
}
