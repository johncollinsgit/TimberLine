<?php

use App\Jobs\RenderMarketplaceVideo;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\Membership;
use App\Services\Marketplace\MakerVideoQualities;
use App\Services\Marketplace\MakerVideoRenderer;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    $this->disk = Storage::fake('marketplace_video');
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify',
        'marketplace.host' => 'marketsandmakers.test', 'app.url' => 'https://app.theeverbranch.test']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach ([true, false] as $public) {
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with((string) $route->getName(), 'marketplace.public.') === $public) {
                $routes->add($route);
            }
        }
    }
    Route::setRoutes($routes);
    $this->host = 'https://marketsandmakers.test';
    $this->maker = Maker::create(['name' => 'The Potter', 'slug' => 'potter', 'status' => 'approved', 'city' => 'Clay', 'story' => 'Stoneware']);
    $this->video = MakerVideo::create(['maker_id' => $this->maker->id, 'title' => 'Firing day', 'format' => 'short', 'theme' => 'behind-the-scenes',
        'source_path' => 'raw.mp4', 'source_type' => 'video/mp4', 'duration' => 2, 'trim_start' => 1, 'trim_end' => 3,
        'status' => 'processing', 'revision' => 3, 'publish_at' => now()->subDay()]);
    $this->watch = $this->host.'/watch/'.$this->video->id;
});

it('delivers byte ranges for current published alternates only and falls back cleanly for legacy films', function () {
    $master = 'renders/approved.mp4';
    $this->disk->put($master, 'original contents');
    $this->video->update(['render_path' => $master, 'status' => 'approved']);
    $this->get($this->watch)->assertOk()->assertSee('data-quality-options="[]"', false);
    $this->get($this->watch.'/film')->assertOk();
    $alternate = MakerVideoQualities::path($master, 3, 360);
    $this->disk->put($alternate, 'low bitrate');
    $this->disk->put(MakerVideoQualities::path($master, 2, 720), 'stale');
    $this->disk->put(MakerVideoQualities::path($master, 3, 720), '');
    $options = MakerVideoQualities::options($this->video);
    expect($options)->toHaveCount(1)->and($options[0]['label'])->toBe('360p');
    $url = $options[0]['url'];
    $this->get($this->watch)->assertOk()->assertSee(json_encode($options, JSON_UNESCAPED_SLASHES))->assertDontSee('renders/approved.mp4');
    $this->get($url, ['Range' => 'bytes=2-5'])->assertStatus(206)->assertHeader('Content-Range', 'bytes 2-5/11')
        ->assertHeader('Content-Length', '4')->assertHeader('Content-Type', 'video/mp4');
    $this->get($url, ['Range' => 'bytes=100-150'])->assertStatus(416);
    foreach (['quality=360', 'quality=360&revision=2', 'quality=720&revision=3', 'quality=1080&revision=3',
        'quality[]=360&revision=3', 'quality=../raw.mp4&revision=3'] as $query) {
        $this->get($this->watch.'/film?'.$query)->assertNotFound();
    }
    $this->video->update(['publish_at' => now()->addDay()]);
    $this->get($url)->assertNotFound();
    $this->video->update(['publish_at' => now()->subDay(), 'status' => 'withdrawn']);
    $this->get($url)->assertNotFound();
    $this->video->update(['status' => 'approved']);
    $this->maker->update(['status' => 'suspended']);
    $this->get($url)->assertNotFound();
    $this->maker->update(['status' => 'approved']);
    config(['marketplace.youtube_films' => ['verified' => ['maker_slug' => $this->maker->slug]]]);
    $this->video->update(['source_type' => MakerVideo::YOUTUBE, 'source_path' => 'verified']);
    expect(MakerVideoQualities::options($this->video))->toBe([]);
    $this->get($url)->assertNotFound();
    $this->video->update(['source_type' => 'video/mp4', 'source_path' => 'raw.mp4']);
    $this->disk->delete($master);
    $this->get($url)->assertNotFound();
    $this->get($this->watch.'/film')->assertNotFound();
});

it('discards the master, poster and both lower qualities if a newer revision wins during rendering', function () {
    $paths = [];
    $renderer = Mockery::mock(MakerVideoRenderer::class);
    $renderer->shouldReceive('render')->once()->andReturnUsing(function ($video, $render) use (&$paths) {
        $paths = MakerVideoQualities::files($render, $video->revision);
        foreach ($paths as $path) {
            $this->disk->put($path, 'stale output');
        }
        $video->update(['revision' => 4]);

        return 2.0;
    });
    (new RenderMarketplaceVideo($this->video->id, 3))->handle($renderer);
    expect($paths)->toHaveCount(4);
    $this->disk->assertMissing($paths);
    expect($this->video->fresh()->render_path)->toBeNull();
});

it('removes the complete old render when a maker revises a draft', function () {
    $owner = Identity::create(['email' => 'potter@example.test', 'active' => true]);
    Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $owner->id, 'role' => 'owner', 'active' => true]);
    DB::table('marketplace_video_invitations')->insert(['maker_id' => $this->maker->id, 'created_at' => now(), 'updated_at' => now()]);
    $master = 'renders/old.mp4';
    $this->video->update(['render_path' => $master, 'status' => 'changes']);
    $paths = MakerVideoQualities::files($master, 3);
    foreach ($paths as $path) {
        $this->disk->put($path, 'old output');
    }
    $this->disk->put($this->video->source_path, 'raw');
    $this->withSession(['marketplace_identity' => $owner->id])
        ->post($this->host.'/maker/'.$this->maker->id.'/studio/'.$this->video->id, [
            'revision' => 3, 'action' => 'draft', 'title' => 'New cut', 'format' => 'short', 'theme' => 'behind-the-scenes',
        ])->assertRedirect()->assertSessionHasNoErrors();
    expect($this->video->fresh()->revision)->toBe(4);
    $this->disk->assertMissing($paths);
    $this->disk->assertExists('raw.mp4');
});

it('creates smaller H.264 versions of the reviewed trim without upscaling or leaking source metadata', function (string $dimensions, array $expected) {
    $ffmpeg = config('marketplace.video_ffmpeg');
    $probe = config('marketplace.video_ffprobe');
    $finder = new ExecutableFinder;
    if ((! $finder->find($ffmpeg) && ! is_file($ffmpeg)) || (! $finder->find($probe) && ! is_file($probe))) {
        $this->markTestSkipped('This integration requires FFmpeg and FFprobe.');
    }
    (new Process([$ffmpeg, '-nostdin', '-y', '-v', 'error', '-f', 'lavfi', '-i', 'testsrc2=size='.$dimensions.':rate=12',
        '-f', 'lavfi', '-i', 'sine=frequency=440', '-t', '4', '-c:v', 'libx264', '-threads', '2', '-preset', 'ultrafast',
        '-c:a', 'aac', '-metadata', 'title=Unpublished raw recording', $this->disk->path('raw.mp4')]))->mustRun();
    (new RenderMarketplaceVideo($this->video->id, 3))->handle(app(MakerVideoRenderer::class));
    $this->video->refresh();
    expect($this->video->status)->toBe('review');
    $this->video->update(['status' => 'approved', 'publish_at' => now()->subMinute()]);
    $options = MakerVideoQualities::options($this->video);
    expect(array_column($options, 'label'))->toBe(array_keys($expected));
    foreach ($expected as $label => $size) {
        $path = MakerVideoQualities::path($this->video->render_path, 3, (int) $label);
        $this->disk->assertExists($path);
        $process = new Process([$probe, '-v', 'error', '-show_entries', 'format=duration:format_tags=title:stream=codec_name,width,height',
            '-of', 'json', $this->disk->path($path)]);
        $info = json_decode($process->mustRun()->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        expect($this->disk->size($path))->toBeLessThan($this->disk->size($this->video->render_path) * 0.9)
            ->and($info['streams'][0]['width'].'x'.$info['streams'][0]['height'])->toBe($size)
            ->and(array_column($info['streams'], 'codec_name'))->toBe(['h264', 'aac'])
            ->and($info['format']['tags']['title'] ?? null)->toBeNull()
            ->and(abs((float) $info['format']['duration'] - 2))->toBeLessThan(0.15);
    }
})->with([
    ['1600x900', ['360p' => '640x360', '720p' => '1280x720']],
    ['3840x960', ['360p' => '1440x360']],
    ['540x960', ['360p' => '360x640']],
    ['320x180', []],
]);
