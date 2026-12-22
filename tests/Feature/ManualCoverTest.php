<?php

namespace Tests\Feature;

use App\Models\DoctrinalMap;
use App\Models\Manual;
use App\Models\ManualEvent;
use App\Models\ManualPhase;
use App\Models\User;
use App\Services\DoctrinalMapPdfPages;
use App\Services\DoctrinalMapReport;
use App\Services\ManualCoverStorage;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class ManualCoverTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): Manual
    {
        $this->seed(RoleSeeder::class);
        Storage::fake('local');
        $map = DoctrinalMap::firstOrCreate(['code' => 'army'], ['name' => 'Mapa de prueba']);
        $category = $map->categories()->create(['name' => 'Categoría']);
        $sub = $category->subcategories()->create(['name' => 'Subcategoría']);
        $type = $map->manualTypes()->create(['code' => 'TST', 'type_name' => 'Tipo']);
        $phase = ManualPhase::create(['code' => 990, 'phase_name' => 'Investigación', 'slug' => 'research']);

        return Manual::create(['manual_name' => 'Manual de prueba', 'code' => 'TST 1',
            'manual_types_id' => $type->id, 'doctrine_subcategory_id' => $sub->id,
            'manual_phases_id' => $phase->id, 'is_active' => true, 'is_published' => true])->refresh();
    }

    private function user(string $role): User
    {
        return User::factory()->create()->assignRole($role);
    }

    private function upload(Manual $manual, string $format, int $version)
    {
        return $this->post(route('manuals.cover.store', $manual->id), [
            'version' => $version, 'cover' => UploadedFile::fake()->image('cover.'.$format, 800, 1000),
        ]);
    }

    public function test_upload_replace_and_protected_read(): void
    {
        $manual = $this->fixture();
        $url = route('manuals.cover.show', $manual->id);
        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($this->user('supervisor'))->get($url)->assertNotFound();
        $this->post(route('manuals.cover.store', $manual->id))->assertForbidden();
        $this->actingAs($this->user('publicados'));
        $version = $manual->lock_version;
        $this->upload($manual, 'jpeg', $version)->assertRedirect(route('manuals.show', $manual->id));
        $manual->refresh();
        $first = $manual->cover_path;
        $this->assertSame($version + 1, $manual->lock_version);
        $this->assertMatchesRegularExpression('~^manual-covers/'.$manual->id.'/[a-f0-9-]+\\.jpg$~', $first);
        $size = getimagesize(Storage::disk('local')->path($first));
        $this->assertSame(IMAGETYPE_JPEG, $size[2]);
        $this->assertLessThanOrEqual(360, $size[0]);
        $this->assertLessThanOrEqual(480, $size[1]);
        $this->actingAs($this->user('supervisor'))->get($url)->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($this->user('admin'));
        $this->upload($manual, 'png', $manual->lock_version)->assertRedirect();
        $manual->refresh();
        $this->assertNotSame($first, $manual->cover_path);
        Storage::disk('local')->assertMissing($first);
        Storage::disk('local')->assertExists($manual->cover_path);
        $this->assertDatabaseHas('manual_events', ['manual_id' => $manual->id, 'action' => 'cover_uploaded']);
        $this->assertDatabaseHas('manual_events', ['manual_id' => $manual->id, 'action' => 'cover_replaced']);
        Storage::disk('local')->delete($manual->cover_path);
        $this->get($url)->assertNotFound();
    }

    public function test_invalid_and_stale_uploads_preserve_the_previous_cover(): void
    {
        $manual = $this->fixture();
        $this->actingAs($this->user('admin'));
        $this->upload($manual, 'jpg', $manual->lock_version)->assertRedirect();
        $manual->refresh();
        $old = $manual->cover_path;
        $url = route('manuals.cover.store', $manual->id);
        foreach ([UploadedFile::fake()->createWithContent('bad.jpg', 'not an image'),
            UploadedFile::fake()->image('wide.png', 3001, 10),
            UploadedFile::fake()->image('large.png')->size(4097)] as $file) {
            $this->post($url, ['version' => $manual->lock_version, 'cover' => $file])->assertSessionHasErrors('cover');
        }
        $this->upload($manual, 'png', $manual->lock_version - 1)->assertStatus(409);
        $this->assertSame($old, $manual->fresh()->cover_path);
        $this->assertSame([$old], Storage::disk('local')->allFiles('manual-covers/'.$manual->id));
    }

    public function test_failed_database_write_keeps_the_previous_cover(): void
    {
        $manual = $this->fixture();
        $this->actingAs($this->user('admin'));
        $this->upload($manual, 'jpg', $manual->lock_version)->assertRedirect();
        $manual->refresh();
        $old = $manual->cover_path;
        ManualEvent::creating(function () { throw new RuntimeException('Fallo simulado'); });
        $this->withoutExceptionHandling();
        try {
            $this->upload($manual, 'png', $manual->lock_version);
            $this->fail('Se esperaba el fallo simulado.');
        } catch (RuntimeException $error) {
            $this->assertSame('Fallo simulado', $error->getMessage());
        }
        $this->assertSame($old, $manual->fresh()->cover_path);
        $this->assertSame([$old], Storage::disk('local')->allFiles('manual-covers/'.$manual->id));
    }

    public function test_failed_storage_write_keeps_the_previous_cover(): void
    {
        $manual = $this->fixture();
        $this->actingAs($this->user('admin'));
        $this->upload($manual, 'jpg', $manual->lock_version)->assertRedirect();
        $manual->refresh();
        $old = $manual->cover_path;
        $disk = Storage::disk('local');
        $broken = \Mockery::mock();
        $broken->shouldReceive('put')->once()->andReturnFalse();
        $broken->shouldReceive('delete')->once()->andReturnTrue();
        Storage::set('local', $broken);
        $this->withoutExceptionHandling();
        try {
            $this->upload($manual, 'png', $manual->lock_version);
            $this->fail('Se esperaba el fallo de escritura.');
        } catch (RuntimeException $error) {
            $this->assertSame('No se pudo guardar la portada.', $error->getMessage());
        } finally {
            Storage::set('local', $disk);
        }
        $this->assertSame($old, $manual->fresh()->cover_path);
        $this->assertSame([$old], $disk->allFiles('manual-covers/'.$manual->id));
    }

    public function test_unmanaged_previous_file_is_never_deleted_or_served(): void
    {
        $manual = $this->fixture();
        Storage::disk('local')->put('historical/cover.jpg', 'historical');
        $manual->cover_path = 'historical/cover.jpg';
        $manual->save();
        $this->actingAs($this->user('admin'));
        $this->get(route('manuals.cover.show', $manual->id))->assertNotFound();
        $this->upload($manual, 'png', $manual->lock_version)->assertRedirect();
        Storage::disk('local')->assertExists('historical/cover.jpg');
    }

    public function test_camera_orientation_and_transparency_are_normalized(): void
    {
        $manual = $this->fixture();
        $storage = app(ManualCoverStorage::class);
        $image = imagecreatetruecolor(80, 120);
        ob_start();
        imagejpeg($image);
        $jpeg = ob_get_clean();
        // Little-endian TIFF with EXIF orientation 6 (90 degrees clockwise).
        $exif = "Exif\0\0"."II".pack('vVv', 42, 8, 1).pack('vvVv', 0x0112, 3, 1, 6)."\0\0".pack('V', 0);
        $jpeg = substr($jpeg, 0, 2)."\xff\xe1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
        $key = $storage->store($manual->id, UploadedFile::fake()->createWithContent('camera.jpg', $jpeg));
        $size = getimagesize($storage->resolve($manual->id, $key));
        $this->assertSame([120, 80], [$size[0], $size[1]]);

        $png = imagecreatetruecolor(20, 30);
        imagealphablending($png, false);
        imagesavealpha($png, true);
        imagefill($png, 0, 0, imagecolorallocatealpha($png, 0, 0, 0, 127));
        ob_start();
        imagepng($png);
        $bytes = ob_get_clean();
        $key = $storage->store($manual->id, UploadedFile::fake()->createWithContent('transparent.png', $bytes));
        $result = imagecreatefromjpeg($storage->resolve($manual->id, $key));
        $this->assertSame([20, 30], [imagesx($result), imagesy($result)]);
        $rgb = imagecolorsforindex($result, imagecolorat($result, 10, 10));
        $this->assertGreaterThan(245, min($rgb['red'], $rgb['green'], $rgb['blue']));
    }

    public function test_incompatible_and_deleted_manuals_are_rejected(): void
    {
        $manual = $this->fixture();
        $this->actingAs($this->user('admin'));
        $manual->is_active = false;
        $manual->save();
        $this->upload($manual, 'jpg', $manual->lock_version)->assertStatus(409);
        $this->get(route('manuals.cover.show', $manual->id))->assertNotFound();
        $manual->is_active = true;
        $manual->is_published = false;
        $manual->save();
        $this->upload($manual, 'jpg', $manual->lock_version)->assertStatus(409);
        $manual->delete();
        $this->upload($manual, 'jpg', $manual->lock_version)->assertNotFound();
        $this->get(route('manuals.cover.show', $manual->id))->assertNotFound();
    }

    public function test_map_and_exports_include_cover_without_exposing_storage(): void
    {
        $manual = $this->fixture();
        $this->actingAs($this->user('admin'));
        $this->upload($manual, 'png', $manual->lock_version)->assertRedirect();
        $manual->refresh();
        $html = $this->get(route('doctrinal-maps.show', 'army'))->assertOk()->getContent();
        $this->assertStringContainsString('/manuals/'.$manual->id.'/cover', $html);
        $this->assertStringNotContainsString($manual->cover_path, $html);
        $report = app(ManualCoverStorage::class)->prepareReport(
            app(DoctrinalMapReport::class)->build(DoctrinalMap::where('code', 'army')->firstOrFail()), true);
        $layout = app(DoctrinalMapPdfPages::class)->build($report, app('dompdf.wrapper')->getDomPDF()->getFontMetrics());
        $cover = $layout['rows'][0]['cells'][0][0];
        $this->assertSame(166.0, (float) $cover['coverWidth']);
        $this->assertSame(207.5, (float) $cover['coverHeight']);
        $pdf = $this->get(route('doctrinal-maps.pdf', 'army'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('~/Type\\s*/Pages\\s*/Kids\\s*\\[[^\\]]*\\]\\s*/Count\\s*1\\b~', $pdf);
        $this->assertMatchesRegularExpression('~/Subtype\\s*/Image~', $pdf);
        $response = $this->get(route('doctrinal-maps.xlsx', 'army'))->assertOk();
        $file = $response->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($file) === true);
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('TST 1', $sheet);
        $this->assertStringNotContainsString($manual->cover_path, $sheet);
        $this->assertFalse($zip->locateName('xl/drawings/drawing1.xml'));
        $zip->close();
    }

    public function test_publications_map_and_a_large_sheet_with_many_covers(): void
    {
        $manual = $this->fixture();
        $this->actingAs($this->user('admin'));
        $this->upload($manual, 'png', $manual->lock_version)->assertRedirect();
        $manual->refresh();
        $publications = DoctrinalMap::firstOrCreate(['code' => 'publications'], ['name' => 'Publicaciones']);
        $category = $publications->categories()->create(['name' => 'Categoría']);
        $sub = $category->subcategories()->create(['name' => 'Subcategoría']);
        $type = $publications->manualTypes()->create(['code' => 'PUB', 'type_name' => 'Publicaciones']);
        $other = Manual::create(['manual_name' => 'Otra publicación', 'code' => 'PUB 1',
            'manual_types_id' => $type->id, 'doctrine_subcategory_id' => $sub->id,
            'manual_phases_id' => $manual->manual_phases_id, 'is_active' => true, 'is_published' => true])->refresh();
        $this->upload($other, 'jpg', $other->lock_version)->assertRedirect();
        $this->get(route('doctrinal-maps.show', 'publications'))->assertOk()
            ->assertSee('/manuals/'.$other->id.'/cover', false);
        $pdf = $this->get(route('doctrinal-maps.pdf', 'publications'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('~/Subtype\\s*/Image~', $pdf);

        $report = app(ManualCoverStorage::class)->prepareReport(app(DoctrinalMapReport::class)
            ->build(DoctrinalMap::where('code', 'army')->firstOrFail()), true);
        $cell = &$report['groups'][0]['rows'][0]['cells'][$manual->manual_types_id];
        $sample = $cell[0];
        $bytes = Storage::disk('local')->get($manual->cover_path);
        for ($i = 1; $i < 60; $i++) {
            $key = 'benchmark/'.$i.'.jpg';
            Storage::disk('local')->put($key, $bytes);
            $cell[] = array_replace($sample, ['id' => 1000 + $i, 'name' => 'Manual de prueba '.$i,
                'code' => 'TST '.$i, 'coverFile' => Storage::disk('local')->path($key)]);
        }
        unset($cell);
        $start = microtime(true);
        $pdf = app(DoctrinalMapPdfPages::class)->render($report)->output();
        $elapsed = microtime(true) - $start;
        $this->assertMatchesRegularExpression('~/Type\\s*/Pages\\s*/Kids\\s*\\[[^\\]]*\\]\\s*/Count\\s*1\\b~', $pdf);
        $this->assertMatchesRegularExpression('~/Subtype\\s*/Image~', $pdf);
        if (getenv('ARTEMIS_COVER_BENCHMARK')) {
            fwrite(STDOUT, sprintf("\n60 portadas: %.2f s, %.2f MiB PDF, pico %.1f MiB\n",
                $elapsed, strlen($pdf) / 1048576, memory_get_peak_usage(true) / 1048576));
        }
    }
}
