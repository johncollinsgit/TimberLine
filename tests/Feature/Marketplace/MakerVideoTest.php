<?php

use App\Jobs\RenderMarketplaceVideo;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Store;
use App\Models\Marketplace\VideoCatalogSource;
use App\Models\Tenant;
use App\Models\TenantSite;
use App\Models\User;
use App\Models\WebsiteProduct;
use App\Services\ManagedWebsite\ConnectedWebsiteService;
use App\Services\Marketplace\MakerVideoCaptions;
use App\Services\Marketplace\MakerVideoCatalog;
use App\Services\Marketplace\MakerVideoRenderer;
use App\Services\Tenancy\TenantModuleAccessResolver;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

it('keeps the editorial Clips separate from Studio originals and honors owner removal and invitation status', function () {
    config(['marketplace.basket_design_preview' => true, 'marketplace.profile' => 'markets']);
    $slug = 'nood-clean-foohcv';
    $this->maker->update(['slug' => $slug, 'name' => 'Nood Clean']);
    mmDeliverKit($this->maker, $this->identity);
    $shop = $this->published.'/makers/'.$slug;
    $url = $shop.'/clips/which-scent';
    $file = $shop.'/features/which-scent.mp4';
    $toggle = $this->studio.'/features/which-scent';
    $this->get($url)->assertNotFound();
    $this->get($file)->assertNotFound();
    $folder = \App\Services\Marketplace\MakerFeatures::folder($this->maker);
    $disk = Storage::disk('marketplace_video');
    $directory = $this->published.'/makers';
    $banner = $shop.'/features/banner.webp';
    $this->get($directory)->assertOk()->assertDontSee($banner);
    $disk->put($folder.'/banner.webp', 'published banner');
    $disk->put($folder.'/edition.json', json_encode(['maker' => $this->maker->id, 'slug' => $slug, 'clips' => ['which-scent', 'keep-the-pump', 'two-generations']]));
    $disk->put($folder.'/which-scent.mp4', 'editorial video');
    $this->get($directory)->assertOk()->assertSee($banner)
        ->assertSeeText('Jim, Deana and Jessica make soaps for laundry, dishes and home.')
        ->assertDontSeeText('Jessica and her husband started');
    $this->get($banner)->assertOk();
    $product = $shop.'/preview/which-scent';
    $outside = 'noodclean.net/shop/p/';
    $this->get($this->published.'/')->assertOk()->assertSee('Home & Cleaning')->assertSee('Preview only')->assertDontSee($outside);
    $this->get($this->published.'/shop')->assertOk()->assertSee('Home & Cleaning')->assertSee('Preview only')->assertDontSee($outside);
    $this->get($this->published.'/shop/category/home-cleaning')->assertOk()->assertSee($product);
    $this->get($this->published.'/shop?q=Nood')->assertOk()->assertSee($product);
    $this->get($this->published.'/shop?delivery=shipping')->assertOk()->assertDontSee($product);
    $this->get($shop)->assertOk()->assertSee($url)->assertSee('banner.webp')->assertSee('logo.webp')->assertDontSee('No products listed yet')
        ->assertSeeText('Meet Nood Clean')->assertSee('IMG_8392.jpg')->assertSee('class="welcome-align-top"', false)->assertDontSee('IMG_8289.JPG')
        ->assertSee($shop.'/clips/two-generations');
    $this->get($shop.'?section=products')->assertOk()->assertSee('Hand soap refill')->assertSee('Laundry soap concentrate')->assertSee($shop.'/preview/dish-soap')->assertDontSee($outside);
    $this->get($shop.'/clips/dish-soap')->assertNotFound();
    $this->get($url)->assertOk()->assertSee('Which scent gets your vote?')->assertSee($product)->assertSee($file)->assertDontSee($outside);
    $this->get($shop.'/clips/keep-the-pump')->assertOk()->assertSee($shop.'/preview/keep-the-pump');
    $this->get($shop.'/clips/two-generations')->assertOk()->assertSee($shop.'/preview/two-generations');
    $this->get($product)->assertOk()->assertSee('Not available to order yet')->assertSee('Follow Nood Clean')->assertDontSee($outside);
    $this->get($product)->assertSee('$12.00')->assertSee('Eucalyptus Spearmint')->assertSee('14 photos')->assertDontSee('Add to bag');
    $this->get($shop.'/preview/32oz-laundry-soap-concentrate')->assertOk()->assertSee('Springtime Linen')
        ->assertSee('Clean Baby')->assertDontSee('Spingtime Linen')->assertSee('value="Beach Vibe" data-index="0"', false);
    $catalog = collect(\App\Services\Marketplace\MakerFeatures::products($this->maker, null))->pluck('catalog');
    expect($catalog)->toHaveCount(15)
        ->and($catalog->sum(fn ($row) => max(1, count($row['options']))))->toBe(55)
        ->and($catalog->pluck('photos')->flatten()->unique())->toHaveCount(63);
    $this->get($file.'?download=1')->assertDownload('which-scent.mp4');
    $this->get($file, ['Range' => 'bytes=0-2'])->assertStatus(206);
    foreach (['kit.json', 'edition.json', 'clip-1.mp4', 'phone.jpg', 'desktop.jpg', 'other.mp4'] as $name) {
        $this->get($shop.'/features/'.$name)->assertNotFound();
    }
    $this->post($toggle, ['visible' => 0])->assertForbidden();
    $review = $this->published.'/maker/'.$this->maker->id.'/bring?review=1';
    $this->get($review)->assertRedirect($shop.'?section=products');
    $other = Identity::create(['email' => 'not-this-shop@example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $other->id])->post($toggle, ['visible' => 0])->assertForbidden();
    $this->get($review)->assertRedirect($shop.'?section=products');
    $this->post($this->published.'/maker/'.$this->maker->id.'/bring/confirm', ['confirm' => 1, 'revision' => (string) Str::uuid()])->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->identity->id])->get($this->studio)->assertOk()->assertSee('Hide from shop');
    $this->post($toggle, ['visible' => 0])->assertRedirect($this->studio.'#features');
    $this->get($product)->assertNotFound();
    $this->get($this->published.'/shop/category/home-cleaning')->assertOk()->assertDontSee($product);
    $this->get($shop)->assertOk()->assertDontSee($url)->assertSee('keep-the-pump');
    $this->get($url)->assertNotFound();
    $this->get($file)->assertNotFound();
    $this->get($this->studio.'/files/clip-1.mp4')->assertOk();
    $this->post($this->studio.'/features/dish-soap', ['visible' => 0])->assertRedirect();
    $this->get($shop.'?section=products')->assertOk()->assertDontSee($shop.'/preview/dish-soap')->assertDontSee($outside);
    $this->post($toggle, ['visible' => 1])->assertRedirect();
    $this->get($url)->assertOk();
    $this->maker->update(['status' => 'pending']);
    $this->get($url)->assertNotFound();
    $this->get($file)->assertNotFound();
    $this->get($directory)->assertOk()->assertDontSee($banner)->assertDontSeeText('Nood Clean');
    expect(MakerVideo::count())->toBe(0)->and(Listing::count())->toBe(0);
});

it('keeps preview links on the marketplace and resolves only matching public listings for that shop', function () {
    $slug = 'nood-clean-foohcv';
    $this->maker->update(['slug' => $slug, 'name' => 'Nood Clean']);
    mmDeliverKit($this->maker, $this->identity);
    $folder = \App\Services\Marketplace\MakerFeatures::folder($this->maker);
    Storage::disk('marketplace_video')->put($folder.'/edition.json', json_encode(['maker' => $this->maker->id, 'slug' => $slug, 'clips' => ['which-scent', 'keep-the-pump', 'two-generations']]));
    $product = $this->published.'/makers/'.$slug.'/preview/which-scent';
    $url = $this->published.'/makers/'.$slug.'/clips/which-scent';
    $outside = 'noodclean.net/shop/p/';
    $listing = $this->maker->listings()->create(['slug' => 'local-soap', 'title' => 'Soap pump', 'category' => 'Home & Cleaning', 'price_cents' => 1500,
        'status' => 'pending', 'stock_quantity' => 3, 'description' => 'Draft only', 'images' => ['/test.jpg']]);
    $this->maker->update(['private_details' => array_replace($this->maker->private_details ?? [], ['import_references' => [
        $listing->id => ['product_id' => config('marketplace-makers.'.$slug.'.clips.which-scent.source_product_id')],
    ]])]);
    $this->get($product)->assertOk()->assertSee('Not available to order yet')->assertSee('Follow Nood Clean')->assertDontSee('Draft only')->assertDontSee($outside);
    $listing->update(['status' => 'approved']);
    $native = $this->published.'/products/local-soap';
    $this->get($product)->assertRedirect($native);
    $this->get($url)->assertOk()->assertSee($native)->assertDontSee($outside);
    $this->get($this->published.'/shop/category/home-cleaning')->assertOk()->assertSee($native)->assertDontSee($product);
    $listing->update(['status' => 'pending']);
    $this->get($product)->assertOk()->assertDontSee($native);
});

function mmDeliverKit(Maker $maker, Identity $owner): string
{
    mmEnableVideoMaker($maker);
    $folder = \App\Services\Marketplace\MakerStudioKit::folder($maker, $owner);
    $disk = Storage::disk('marketplace_video');
    $bytes = "\0\0\0\x18ftypmp42\0\0\0\0mp42isom".str_repeat("\0", 128);
    $hash = hash('sha256', $bytes);
    $disk->put($folder.'/kit.json', json_encode([
        'domain' => 'clay.test',
        'introduction' => 'Welcome to my pottery studio.',
        'clips' => [['title' => 'At the wheel', 'description' => 'A blue cup', 'theme' => 'maker-showcases', 'sha256' => $hash]],
        'copy' => [['key' => hash('sha256', 'cup'), 'title' => 'Cup', 'original' => hash('sha256', 'Old label'), 'description' => 'New label']],
    ]));
    $disk->put($folder.'/clip-1.mp4', $bytes);
    $disk->put($folder.'/clip-1.jpg', 'poster');
    $disk->put($folder.'/clip-1.vtt', "WEBVTT\n\n00:00:00.000 --> 00:00:02.000\nPottery.");

    return $hash;
}

it('keeps studio gifts private to the intended current owner with private range playback and downloads', function () {
    $hash = mmDeliverKit($this->maker, $this->identity);
    $file = $this->studio.'/files/clip-1.mp4';
    $this->get($file)->assertForbidden();
    $other = Identity::create(['email' => 'someone-else@example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $other->id])->get($file)->assertForbidden();
    Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $other->id, 'active' => true, 'role' => 'owner']);
    $this->get($file)->assertNotFound();
    $this->get($this->studio)->assertOk()->assertDontSee('At the wheel');
    $this->post($this->studio.'/keep/1', ['version' => $hash])->assertNotFound();
    $this->withSession(['marketplace_identity' => $this->identity->id])->get($this->studio)
        ->assertOk()->assertSee('At the wheel')->assertSee('clip-1.vtt')->assertSee('Edit draft');
    $this->get($file.'?download=1')->assertOk()->assertDownload('market-clip-1.mp4')->assertHeader('Content-Type', 'video/mp4');
    $playback = $this->get($file, ['Range' => 'bytes=0-9'])->assertStatus(206)->assertHeader('Content-Length', '10');
    expect($playback->headers->hasCacheControlDirective('private'))->toBeTrue()
        ->and($playback->headers->hasCacheControlDirective('no-store'))->toBeTrue()
        ->and($playback->headers->hasCacheControlDirective('public'))->toBeFalse();
    $this->get($this->studio.'/files/kit.json')->assertNotFound();
    $this->get($this->studio.'/files/render.mp4')->assertNotFound();
    $this->get($this->studio.'/files/clip-2.mp4')->assertNotFound();
    DB::table('marketplace_video_invitations')->delete();
    $this->get($file)->assertNotFound();
    $this->post($this->studio.'/keep/1', ['version' => $hash])->assertNotFound();
    expect(MakerVideo::count())->toBe(0);
});

it('only saves a studio gift as a private draft once even when submission fields are supplied', function () {
    $hash = mmDeliverKit($this->maker, $this->identity);
    $url = $this->studio.'/keep/1';
    $this->withSession(['marketplace_identity' => $this->identity->id])->post($url, ['version' => 'stale'])->assertStatus(409);
    $this->post($url, ['version' => $hash, 'action' => 'publish', 'title' => 'Bad', 'rights' => 1, 'timing' => 'now'])
        ->assertSessionHasNoErrors()->assertRedirect();
    $video = MakerVideo::sole();
    expect($video->status)->toBe('draft')->and($video->title)->toBe('At the wheel')
        ->and($video->format)->toBe('short')->and($video->publish_at)->toBeNull()
        ->and($video->captions)->toContain('Pottery.')->and($video->first_submitted_at)->toBeNull();
    Storage::disk('marketplace_video')->assertExists($video->source_path);
    $this->post($url, ['version' => $hash])->assertRedirect($this->studio.'/'.$video->id);
    expect(MakerVideo::count())->toBe(1);
    Queue::assertNothingPushed();
});

it('resumes an import review for its owner and keeps another maker out', function () {
    $review = $this->published.'/maker/'.$this->maker->id.'/bring?review=1';
    $password = 'demo-only-password';
    \App\Models\Marketplace\IdentityFactor::create(['identity_id' => $this->identity->id, 'version' => 1,
        'password_hash' => \Illuminate\Support\Facades\Hash::make($password)]);
    $this->get($review)->assertRedirect(route('marketplace.public.account', ['role' => 'maker']));
    $this->post(route('marketplace.public.password.login'), ['role' => 'maker', 'email' => $this->identity->email, 'password' => $password])
        ->assertRedirect($review)->assertSessionMissing('mm_import_review');
    $this->get($review)->assertOk();
    $this->get($this->published.'/maker/999999/bring?review=1')->assertForbidden();
});

it('resumes an emailed studio link only after the intended owner signs in', function () {
    mmDeliverKit($this->maker, $this->identity);
    $destination = ['role' => 'maker', 'maker' => $this->maker->slug];
    $url = $this->studio.'/open/clip-1';
    $password = 'demo-only-password';
    \App\Models\Marketplace\IdentityFactor::create(['identity_id' => $this->identity->id, 'version' => 1,
        'password_hash' => \Illuminate\Support\Facades\Hash::make($password)]);
    $this->get($url)->assertRedirect(route('marketplace.public.account', $destination));
    $this->post(route('marketplace.public.password.login'), $destination + ['email' => $this->identity->email, 'password' => $password])
        ->assertRedirect($url)->assertSessionMissing('mm_studio_kit');
    $this->get($url)->assertRedirect($this->studio.'#clip-1');
    $this->get($this->studio.'/open/import')->assertRedirect($this->published.'/maker/'.$this->maker->id.'/bring');
    $this->get($this->studio.'/open/products')->assertRedirect($this->published.'/maker/'.$this->maker->id.'?tab=products');
    $this->get($this->studio.'/open/dates')->assertRedirect($this->published.'/maker/'.$this->maker->id.'/markets/plan');
    $update = $this->published.'/maker/'.$this->maker->id.'/update';
    $this->get($this->studio.'/open/intro')->assertRedirect($update.'?welcome=1');
    $this->get($update.'?welcome=1')->assertOk()->assertSee('Welcome to my pottery studio.');
    $this->get($update)->assertOk()->assertDontSee('Welcome to my pottery studio.');
    expect(\App\Models\Marketplace\CommunityEntry::count())->toBe(0);
    $this->get($this->studio.'/open/other')->assertNotFound();
});

it('applies only selected suggested text to the same unchanged website item', function () {
    mmDeliverKit($this->maker, $this->identity);
    $this->withSession(['marketplace_identity' => $this->identity->id])->get($this->studio)->assertOk();
    $kit = \App\Services\Marketplace\MakerStudioKit::forOwner(request(), $this->maker);
    $key = hash('sha256', 'cup');
    $item = ['key' => $key, 'title' => 'Cup', 'description' => 'Old label'];
    $source = ['type' => 'website', 'url' => 'https://www.clay.test/shop', 'items' => [$item]];
    expect($kit->reviewed($source, [$key])['items'][0]['description'])->toBe('New label')
        ->and($kit->reviewed($source, []))->toBe($source);
    foreach ([['type' => 'csv'], ['url' => 'https://clay.test.example'], ['items' => [['description' => 'Revised'] + $item]],
        ['items' => [['key' => 'elsewhere'] + $item]]] as $change) {
        expect($kit->reviewed($change + $source, [$key]))->toBe($change + $source);
    }
});

it('imports selected public channel metadata once and requires native footage to submit', function () {
    mmEnableVideoMaker($this->maker);
    $channel = 'UCbzQ9XZQutOW1ufaeD0tPFg';
    config(['marketplace.youtube_read_key' => 'test', 'marketplace.maker_youtube_channels' => [$this->maker->slug => $channel]]);
    $row = ['id' => 'acmevideo01', 'snippet' => ['channelId' => $channel, 'title' => 'A studio tour', 'liveBroadcastContent' => 'none', 'publishedAt' => '2022-06-02T04:06:15Z'],
        'contentDetails' => ['duration' => 'PT23M8S'], 'status' => ['privacyStatus' => 'public', 'uploadStatus' => 'processed']];
    $other = $row;
    $other['id'] = 'acmevideo02';
    $other['snippet']['title'] = 'Another maker';
    $other['snippet']['channelId'] = 'other';
    $private = $row;
    $private['id'] = 'acmevideo03';
    $private['status']['privacyStatus'] = 'unlisted';
    $ids = [$row['id'], $other['id'], $private['id']];
    Http::fake(['*/playlistItems*' => Http::response(['items' => array_map(fn ($id) => ['contentDetails' => ['videoId' => $id]], $ids)]),
        '*/videos*' => Http::response(['items' => [$row, $other, $private]])]);
    $this->post($this->studio.'/youtube', ['films' => $ids])->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->identity->id])->get($this->studio.'/youtube')->assertOk()->assertSee('A studio tour')->assertSee('2022-06-01')->assertDontSee('Another maker');
    $this->post($this->studio.'/youtube', ['films' => $ids])->assertSessionHasNoErrors();
    $this->post($this->studio.'/youtube', ['films' => $ids])->assertSessionHasNoErrors();
    $film = MakerVideo::sole();
    expect($film->status)->toBe('draft')->and($film->duration)->toBe(1388.0)->and($film->format)->toBe('long');
    $this->get($this->studio.'?kind=draft&q=tour')->assertOk()->assertSee('Needs video file')->assertSee('Jun 1, 2022');
    $this->get($this->studio.'?kind=short')->assertDontSee('A studio tour');
    $url = $this->studio.'/'.$film->id;
    $this->get($url)->assertOk()->assertSee('YouTube Studio');
    $this->get($url.'/source')->assertNotFound();
    $this->post($url, [...$this->draft, 'revision' => 1])->assertSessionHasErrors('source');
    Queue::assertNothingPushed();
    $this->post($url, [...$this->draft, 'revision' => 1, 'source' => UploadedFile::fake()->create('tour.mp4', 12, 'video/mp4')])->assertSessionHasNoErrors();
    expect($film->refresh()->source_type)->toBe('video/mp4')->and($film->source_post_url)->toBe('https://www.youtube.com/watch?v=acmevideo01');
    $this->post($this->studio.'/youtube', ['films' => $ids])->assertSessionHasNoErrors();
    expect(MakerVideo::sole()->status)->toBe('processing')
        ->and($film->youtubePublishedAt()->toDateString())->toBe('2022-06-01')
        ->and($film->publish_at)->toBeNull();
    $film->update(['format' => 'long', 'status' => 'approved', 'render_path' => 'render.mp4', 'publish_at' => now()->addDay()]);
    $this->get($this->published.'/watch/'.$film->id)->assertNotFound();
    $this->get($this->studio)->assertSee('Scheduled')->assertDontSee('Jun 1, 2022');
    $film->update(['publish_at' => now()->subMinute()]);
    foreach ([$this->studio, $this->published.'/watch', $this->published.'/watch/'.$film->id] as $page) {
        $this->get($page)->assertOk()->assertSee('datetime="2022-06-01"', false)->assertSee('Jun 1, 2022');
    }
    $this->post($url, [...$this->draft, 'revision' => $film->revision, 'action' => 'draft',
        'source_post_url' => 'https://www.youtube.com/watch?v=acmevideo77', 'youtube_published_at' => '1999-01-01T12:00:00Z',
    ])->assertSessionHasNoErrors();
    expect($film->refresh()->youtubePublishedAt())->toBeNull();
});

it('displays the original date of a verified archive film and keeps it during replacement', function () {
    $this->maker->update(['slug' => 'modern-forestry-nmeiji']);
    mmEnableVideoMaker($this->maker);
    $film = MakerVideo::create(['maker_id' => $this->maker->id, 'format' => 'long', 'title' => 'The market',
        'source_type' => 'video/mp4', 'source_path' => 'private/raw.mp4', 'render_path' => 'render.mp4',
        'source_post_url' => 'https://www.youtube.com/watch?v=GntVIlHJFPE',
        'status' => 'approved', 'publish_at' => '2022-06-25 01:57:40']);
    $this->withSession(['marketplace_identity' => $this->identity->id]);
    foreach ([$this->studio, $this->published.'/watch', $this->published.'/watch/'.$film->id] as $page) {
        $this->get($page)->assertOk()->assertSee('datetime="2022-06-24"', false)->assertSee('Jun 24, 2022');
    }
    $this->post($this->studio.'/'.$film->id, [...$this->draft, 'revision' => 1, 'action' => 'draft',
        'source' => UploadedFile::fake()->create('better.mp4', 12, 'video/mp4'),
    ])->assertSessionHasNoErrors();
    expect($film->refresh()->studio_options['youtube_published_at'])->toBe('2022-06-25T01:57:40Z')
        ->and($film->publish_at)->toBeNull()->and($film->youtubePublishedAt()->toDateString())->toBe('2022-06-24');
});

it('keeps an approved linked film live until a real replacement is supplied and carries its identity forward', function () {
    $this->maker->update(['slug' => 'modern-forestry-nmeiji']);
    mmEnableVideoMaker($this->maker);
    $film = MakerVideo::create(['maker_id' => $this->maker->id, 'format' => 'long', 'title' => 'Our story',
        'source_type' => MakerVideo::YOUTUBE, 'source_path' => 'HvqxBaLTTiY', 'source_post_url' => 'https://www.youtube.com/watch?v=HvqxBaLTTiY',
        'status' => 'approved', 'views' => 17, 'publish_at' => now()]);
    $url = $this->studio.'/'.$film->id;
    $this->withSession(['marketplace_identity' => $this->identity->id])->get($url)->assertOk()->assertSee('Check the original');
    $this->get($url.'/source')->assertNotFound();
    $draft = [...$this->draft, 'revision' => 1, 'action' => 'draft', 'format' => 'long'];
    $this->post($url, $draft)->assertSessionHasErrors('source');
    expect(MakerVideo::published()->sole()->id)->toBe($film->id);
    $this->post($url, [...$draft, 'source' => UploadedFile::fake()->create('tour.mp4', 12, 'video/mp4')])->assertSessionHasNoErrors();
    expect(MakerVideo::sole()->id)->toBe($film->id)->and($film->refresh()->views)->toEqual(17)
        ->and($film->source_type)->toBe('video/mp4')->and($film->status)->toBe('draft');
});

it('honors scheduled link-only release through review and retires links on the next draft', function () {
    mmEnableVideoMaker($this->maker);
    $this->withSession(['marketplace_identity' => $this->identity->id]);
    $when = now()->addDay()->startOfMinute();
    $input = [...$this->draft, 'format' => 'long', 'timing' => 'schedule', 'visibility' => 'unlisted',
        'publish_at' => $when->copy()->timezone(config('marketplace.timezone'))->format('Y-m-d\TH:i'),
        'paid' => '1', 'playlist' => 'At the wheel', 'cover' => UploadedFile::fake()->image('cover.png', 420, 270),
        'source' => UploadedFile::fake()->create('tour.mp4', 12, 'video/mp4')];
    $this->post($this->studio, [...$input, 'publish_at' => '2020-01-01T12:00'])->assertSessionHasErrors('publish_at');
    $this->post($this->studio, $input)->assertSessionHasNoErrors();
    $film = MakerVideo::sole();
    $this->get($this->studio.'/'.$film->id.'/cover')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $renderer = Mockery::mock(MakerVideoRenderer::class);
    $renderer->shouldReceive('render')->once()->andReturnUsing(function ($video, $path) {
        $disk = Storage::disk('marketplace_video');
        $disk->put($path, 'rendered');
        $disk->copy($video->studio_options['cover'], $path.'.jpg');

        return 12;
    });
    (new RenderMarketplaceVideo($film->id, 1))->handle($renderer);
    $this->actingAs($this->operator)->post($this->reviews.'/'.$film->id, ['action' => 'approve', 'revision' => 1])->assertSessionHasNoErrors();
    expect($film->refresh()->status)->toBe('unlisted')->and($film->publish_at->equalTo($when))->toBeTrue();
    $link = $this->published.'/watch/shared/'.$film->id.'/'.$film->shareKey();
    $this->get($link)->assertNotFound();
    $this->travel(25)->hours();
    $this->get($link)->assertOk()->assertSee('Paid promotion')->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
    $this->get($link.'/film')->assertOk();
    $this->get($link.'/captions')->assertOk();
    $this->get($link.'/poster')->assertOk();
    $this->get(str_replace($film->shareKey(), str_repeat('d', 64), $link).'/film')->assertNotFound();
    $this->get($this->published.'/watch/'.$film->id)->assertNotFound();
    $this->get($this->published.'/watch/'.$film->id.'/film')->assertNotFound();
    expect(MakerVideo::published()->exists())->toBeFalse();
    $this->post($this->studio.'/'.$film->id, [...$this->draft, 'revision' => 1, 'action' => 'draft'])->assertSessionHasNoErrors();
    $this->get($link.'/film')->assertNotFound();
});

it('keeps playlist and keyword searches scoped to the maker and filters out private videos', function () {
    mmEnableVideoMaker($this->maker);
    $other = Maker::create(['name' => 'Other', 'slug' => 'other', 'city' => 'Easley', 'status' => 'approved', 'story' => 'Another shop']);
    $film = MakerVideo::create(['maker_id' => $this->maker->id, 'format' => 'long', 'title' => 'Market setup', 'source_path' => 'private/raw.mp4',
        'source_type' => 'video/mp4', 'render_path' => 'render.mp4', 'status' => 'approved', 'publish_at' => now(),
        'studio_options' => ['playlist' => 'Saturday', 'keywords' => 'ceramics']]);
    foreach ([['Next market', 'approved', $this->maker->id], ['Setup outtakes', 'unlisted', $this->maker->id], ['Another shop', 'approved', $other->id]] as [$title, $status, $makerId]) {
        $film->replicate()->fill(['maker_id' => $makerId, 'title' => $title, 'status' => $status])->save();
    }
    $this->get($this->published.'/watch?maker=pilot-maker&playlist=Saturday')->assertOk()->assertSee('Market setup')->assertSee('Next market')
        ->assertDontSee('Setup outtakes')->assertDontSee('Another shop');
    $this->get($this->published.'/watch/'.$film->id)->assertOk()->assertSee('Next market')->assertSee('playlist=Saturday')->assertDontSee('Setup outtakes');
    $this->withSession(['marketplace_identity' => $this->identity->id])->get($this->studio.'?q=ceramics')->assertOk()
        ->assertSee('Setup outtakes')->assertDontSee('Another shop');
});

it('rejects cross-shop recommendations and enforces the child audience setting on the server', function () {
    mmEnableVideoMaker($this->maker);
    $this->withSession(['marketplace_identity' => $this->identity->id]);
    $other = Maker::create(['name' => 'Other', 'slug' => 'other', 'city' => 'Easley', 'status' => 'approved', 'story' => 'Another shop']);
    $film = MakerVideo::create(['maker_id' => $other->id, 'format' => 'long', 'title' => 'Other video', 'source_path' => 'private/raw.mp4', 'source_type' => 'video/mp4', 'render_path' => 'render.mp4', 'status' => 'approved', 'publish_at' => now()]);
    $input = [...$this->draft, 'format' => 'long', 'source' => UploadedFile::fake()->create('tour.mp4', 12, 'video/mp4'), 'children' => 1, 'comments' => 1];
    $this->post($this->studio, [...$input, 'related' => $film->id])->assertSessionHasErrors('related');
    $this->post($this->studio, $input)->assertSessionHasNoErrors();
    $video = MakerVideo::whereMakerId($this->maker->id)->sole();
    $video->update(['status' => 'approved', 'render_path' => 'render.mp4', 'publish_at' => now()]);
    $this->get($this->published.'/watch/'.$video->id)->assertOk()->assertSee('Comments are off')->assertDontSee('Leave a comment');
    expect(fn () => app(\App\Services\Marketplace\VideoComments::class)->submit($this->identity, $video, ['video_revision' => 1]))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

it('binds Meta consent to the initiating browser and exchanges only a matching desktop proof once', function () {
    config(['marketplace.studio_meta' => ['id' => 'example-app', 'secret' => 'fixture-secret', 'login_config' => 'example-config']]);
    $base = $this->published.'/studio-auth/meta';
    $verifier = str_repeat('v', 58);
    $state = str_repeat('s', 43);
    $proof = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    $start = $this->get($base.'/start?'.http_build_query(['state' => $state, 'code_challenge' => $proof, 'code_challenge_method' => 'S256']))->assertRedirect();
    $url = $start->headers->get('Location');
    expect(parse_url($url, PHP_URL_HOST))->toBe('www.facebook.com');
    parse_str(parse_url($url, PHP_URL_QUERY), $query);
    expect($query['config_id'])->toBe('example-config')
        ->and($query['redirect_uri'])->toBe($base.'/callback');
    $callback = $base.'/callback?'.http_build_query(['state' => $query['state'], 'code' => 'fixture-provider-code']);
    $this->withSession(['studio_meta_nonce' => 'different-browser'])->get($callback)->assertBadRequest();
    $result = $this->withSession(['studio_meta_nonce' => $query['state']])->get($callback)->assertRedirect();
    $target = $result->headers->get('Location');
    expect(strtok($target, '?'))->toBe('http://127.0.0.1:47837/studio-callback');
    parse_str(parse_url($target, PHP_URL_QUERY), $desktop);
    expect($desktop['state'])->toBe($state)->and($desktop['code'])->not->toBe('fixture-provider-code');
    $this->get($callback)->assertBadRequest();
    $this->post($base.'/redeem', ['code' => $desktop['code'], 'verifier' => str_repeat('x', 60)])->assertBadRequest();
    Http::assertNothingSent();
    Http::fakeSequence('https://graph.facebook.com/v27.0/oauth/access_token')
        ->push(['access_token' => 'fixture-short'])
        ->push(['access_token' => 'fixture-long', 'expires_in' => 5000, 'private_other_field' => 'omit']);
    $form = ['code' => $desktop['code'], 'verifier' => $verifier];
    $this->post($base.'/redeem', $form)->assertOk()->assertExactJson(['access_token' => 'fixture-long', 'expires_in' => 5000]);
    $this->post($base.'/redeem', $form)->assertBadRequest();
    Http::assertSentCount(2);
});

it('closes Meta sign-in when unconfigured and handles declined consent on the fixed loopback URL', function () {
    $base = $this->published.'/studio-auth/meta';
    $state = str_repeat('k', 43);
    $query = http_build_query(['state' => $state, 'code_challenge' => str_repeat('a', 43), 'code_challenge_method' => 'S256']);
    config(['marketplace.studio_meta' => []]);
    $this->get($base.'/start?'.$query)->assertServiceUnavailable();
    config(['marketplace.studio_meta' => ['id' => 'example', 'login_config' => 'config', 'secret' => 'fixture']]);
    $this->get($base.'/start?state=invalid')->assertBadRequest();
    $start = $this->get($base.'/start?'.$query)->assertRedirect();
    parse_str(parse_url($start->headers->get('Location'), PHP_URL_QUERY), $params);
    $this->get($base.'/callback?state='.$params['state'].'&error=access_denied')
        ->assertRedirect('http://127.0.0.1:47837/studio-callback?state='.$state.'&error=denied');
    Http::assertNothingSent();
});

beforeEach(function () {
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'everbranch', 'marketplace.host' => 'marketsandmakers.test', 'app.url' => 'https://app.theeverbranch.test']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $sorted = new Illuminate\Routing\RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => str_starts_with((string) $route->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $sorted->add($route);
    }
    Route::setRoutes($sorted);
    $this->withoutVite();
    Http::preventStrayRequests();
    Storage::fake('marketplace_video')->put('render.mp4', 'studio fixture');
    Queue::fake();
    $tenant = Tenant::create(['name' => 'Markets and Makers', 'slug' => 'markets-and-makers']);
    Store::create(['tenant_id' => $tenant->id, 'name' => $tenant->name, 'host' => 'marketsandmakers.test', 'verified_at' => now()]);
    $this->operator = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $this->operator->tenants()->attach($tenant->id, ['role' => 'owner', 'membership_active' => true]);
    $this->maker = Maker::create(['name' => 'Pilot maker', 'slug' => 'pilot-maker', 'city' => 'Easley', 'story' => 'An independent maker.', 'status' => 'approved']);
    $this->identity = Identity::create(['email' => 'pilot@example.test', 'active' => true]);
    Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $this->identity->id, 'active' => true, 'role' => 'owner']);
    $this->published = 'https://marketsandmakers.test';
    $this->studio = $this->published.'/maker/'.$this->maker->id.'/studio';
    $this->reviews = 'https://app.theeverbranch.test/marketplace/operations/videos';
    $this->draft = [
        'title' => 'Throwing a cup', 'description' => 'Shaping the rim by hand', 'theme' => 'behind-the-scenes', 'format' => 'short', 'action' => 'submit',
        'revision' => 0, 'trim_start' => 3, 'trim_end' => 15, 'captions' => "WEBVTT\n\n00:00.000 --> 00:02.000\nThe rim.",
    ];
});

it('publishes the verified Modern Forestry film as a separate reversible post with its own views', function () {
    $this->maker->update(['slug' => 'modern-forestry-nmeiji']);
    $old = MakerVideo::create(['maker_id' => $this->maker->id, 'title' => 'Pricing a first candle batch', 'format' => 'short',
        'source_path' => 'private/old.mp4', 'source_type' => 'video/mp4', 'render_path' => 'old.mp4',
        'duration' => 23.08, 'status' => 'approved', 'publish_at' => now()->subDays(7), 'views' => 3]);
    $published = $old->publish_at;
    config(['marketplace.youtube_read_key' => 'fixture']);
    $row = ['id' => 'HvqxBaLTTiY', 'snippet' => ['channelId' => 'UCbzQ9XZQutOW1ufaeD0tPFg', 'title' => 'The Story Of Modern Forestry SMALL BUSINESS SUCCESS'],
        'status' => ['privacyStatus' => 'public', 'embeddable' => true], 'contentDetails' => ['duration' => 'PT16M45S']];
    Http::fake(['www.googleapis.com/youtube/v3/videos*' => Http::response(['items' => [$row]])]);
    $this->artisan('marketplace:modern-forestry-film')->assertSuccessful();
    expect(MakerVideo::count())->toBe(1);
    $this->artisan('marketplace:modern-forestry-film --publish')->assertSuccessful();
    $this->artisan('marketplace:modern-forestry-film --publish')->assertSuccessful();
    $film = MakerVideo::published()->sole();
    expect($film->id)->not->toBe($old->id)->and($old->fresh()->status)->toBe('withdrawn')->and($old->fresh()->views)->toBe(3)
        ->and($film->views)->toBe(0)->and($film->duration)->toBe(1005.0)->and($film->source_post_url)->toBe('https://www.youtube.com/watch?v=HvqxBaLTTiY');
    $watch = $this->published.'/watch/'.$film->id;
    $this->get($watch)->assertOk()->assertSee('Watch on YouTube')->assertSee($film->source_post_url)->assertDontSee('data-youtube-film=', false)->assertDontSee('<iframe', false)
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')->assertDontSee('<video ', false);
    $this->get($watch.'/film')->assertNotFound();
    $this->get($watch.'/poster.jpg')->assertOk()->assertHeader('Content-Type', 'image/webp');
    $this->get($this->published.'/')->assertOk()->assertSee('data-home-choices', false)
        ->assertSee($film->title)->assertDontSee($old->title);
    foreach (['/makers/'.$this->maker->slug, '/watch?format=long'] as $path) {
        $this->get($this->published.$path)->assertOk()->assertSee($film->title)->assertDontSee($old->title);
    }
    $this->get($this->published.'/watch/'.$old->id)->assertNotFound();
    $this->withCookie(config('session.cookie'), \Illuminate\Support\Str::random(40));
    $this->post($watch.'/play')->assertNotFound();
    expect($film->fresh()->views)->toBe(0)->and($old->fresh()->views)->toBe(3);
    $this->artisan('marketplace:modern-forestry-film --restore')->assertSuccessful();
    $this->artisan('marketplace:modern-forestry-film --restore')->assertSuccessful();
    expect(MakerVideo::published()->sole()->id)->toBe($old->id)->and($old->fresh()->publish_at->equalTo($published))->toBeTrue()
        ->and($film->fresh()->status)->toBe('withdrawn')->and($film->fresh()->views)->toBe(0);
});

it('keeps a film private when the provider denies embedding or the maker does not own its channel', function () {
    $source = ['id' => 'HvqxBaLTTiY', 'snippet' => ['channelId' => 'UCbzQ9XZQutOW1ufaeD0tPFg', 'title' => 'Source'],
        'status' => ['privacyStatus' => 'public', 'embeddable' => false], 'contentDetails' => ['duration' => 'PT16M45S']];
    config(['marketplace.youtube_read_key' => 'fixture']);
    Http::fake(['www.googleapis.com/youtube/v3/videos*' => Http::response(['items' => [$source]])]);
    $wrong = MakerVideo::create(['maker_id' => $this->maker->id, 'title' => 'Other maker', 'format' => 'long', 'status' => 'approved',
        'source_type' => MakerVideo::YOUTUBE, 'source_path' => 'HvqxBaLTTiY', 'publish_at' => now()]);
    $this->get($this->published.'/watch/'.$wrong->id)->assertNotFound();
    $this->maker->update(['slug' => 'modern-forestry-nmeiji']);
    expect(fn () => \Illuminate\Support\Facades\Artisan::call('marketplace:modern-forestry-film', ['--publish' => true]))
        ->toThrow(RuntimeException::class, 'YouTube did not confirm');
    expect(MakerVideo::count())->toBe(1);
});

it('exports the maker editor and shoppable player for the isolated browser fixtures', function () {
    if (! getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
        $this->markTestSkipped('Rendered browser fixtures are opt-in.');
    }
    $this->withVite();
    $directory = storage_path('framework/testing/marketplace-console');
    \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
    mmEnableVideoMaker($this->maker);
    $listing = Listing::create(['maker_id' => $this->maker->id, 'slug' => 'studio-test-cup', 'title' => 'Studio test cup', 'variant_label' => '8 oz', 'category' => 'Ceramics', 'description' => 'Cup', 'price_cents' => 2000, 'images' => [], 'status' => 'approved']);
    $video = MakerVideo::create(['maker_id' => $this->maker->id, 'title' => 'Throwing a cup', 'format' => 'long', 'source_path' => 'private/raw.mp4', 'source_type' => 'video/mp4', 'render_path' => 'render.mp4', 'duration' => 12, 'status' => 'approved', 'publish_at' => now()]);
    \App\Models\Marketplace\Market::create(['name' => 'River Fair', 'slug' => 'river-fair', 'status' => 'published',
        'address' => 'Market Street', 'timezone' => 'America/New_York', 'starts_at' => now()->addDay(),
        'ends_at' => now()->addDays(2), 'created_by' => \App\Models\User::factory()->create()->id]);
    $video->update([
        'description' => "0:00 Preparing the clay\n0:06 Shaping the rim\nhttps://marketsandmakers.test/markets/river-fair",
        'captions' => "WEBVTT\n\n00:00.000 --> 00:03.000\nCenter the clay.\n\n00:06.000 --> 00:09.000\nShape the rim.\n",
    ]);
    $video->tags()->create(['product_key' => 'marketplace:'.$listing->id, 'label' => 'Cup', 'start_seconds' => 2, 'end_seconds' => 4]);
    $editor = $this->withSession(['marketplace_identity' => $this->identity->id])->get($this->studio.'/new')->assertOk();
    $player = $this->get($this->published.'/watch/'.$video->id)->assertOk();
    file_put_contents($directory.'/video-editor.html', $editor->getContent());
    file_put_contents($directory.'/video-player.html', $player->getContent());
    $second = $video->replicate();
    $second->title = 'Second studio film';
    $second->save();
    // The two-clip fixture uses the same IDs and product tags as the long player.
    $listing->update(['stock_quantity' => 2, 'images' => ['/images/marketplace/studio.jpg']]);
    MakerVideo::whereKey([$video->id, $second->id])->update(['format' => 'short']);
    file_put_contents($directory.'/video-clips.html', $this->get($this->published.'/watch/clips')->assertOk()->getContent());
    MakerVideo::whereKey([$video->id, $second->id])->update(['format' => 'long']);
    foreach (range(1, 8) as $index) {
        $short = $video->replicate();
        $short->format = 'short';
        $short->title = 'Making a cup '.$index;
        $short->save();
    }
    $second->update(['source_post_url' => 'https://www.youtube.com/watch?v=acmevideo01',
        'studio_options' => ['youtube_published_at' => '2022-06-02T04:06:15Z']]);
    file_put_contents($directory.'/video-inline.html', $this->get($this->published.'/watch')->assertOk()->getContent());
    $previousDesign = config()->getMany(['marketplace.basket_design_preview', 'marketplace.profile']);
    config(['marketplace.basket_design_preview' => true, 'marketplace.profile' => 'markets']);
    file_put_contents($directory.'/video-navigation.html', $this->get($this->published.'/watch')->assertOk()->assertSee('data-watch-index')->assertSee('data-market-tent')->getContent());
    config($previousDesign);
    $shorts = $this->get($this->published.'/watch?format=short')->assertOk();
    file_put_contents($directory.'/video-shorts.html', $shorts->getContent());
    file_put_contents($directory.'/video-shorts-next.html', $this->get($shorts->viewData('videos')->nextPageUrl())->assertOk()->getContent());
    $this->maker->update(['slug' => 'modern-forestry-nmeiji']);
    $film = MakerVideo::create(['maker_id' => $this->maker->id, 'title' => 'Modern Forestry story fixture',
        'format' => 'long', 'theme' => 'starting-a-business', 'source_type' => MakerVideo::YOUTUBE,
        'source_path' => 'HvqxBaLTTiY', 'duration' => 1005, 'status' => 'approved', 'publish_at' => now()]);
    file_put_contents($directory.'/video-youtube.html', $this->get($this->published.'/watch/'.$film->id)->assertOk()->getContent());
    for ($i = 1; $i <= 5; $i++) {
        Maker::create(['name' => 'Weaver '.$i, 'slug' => 'weaver-'.$i, 'city' => 'Easley', 'status' => 'approved', 'story' => 'Handwoven textiles from an Upstate studio.']);
    }
    $this->app['session']->flush();
    file_put_contents($directory.'/maker-directory.html', $this->get($this->published.'/makers')->assertOk()->getContent());
});

it('keeps English CC selectable in Watch and review but only defaults it on for long films', function (string $format) {
    $video = MakerVideo::create([
        'maker_id' => $this->maker->id, 'title' => 'Captioned video', 'theme' => 'maker-showcases', 'format' => $format,
        'source_path' => 'private/raw.mp4', 'source_type' => 'video/mp4', 'render_path' => 'render.mp4',
        'duration' => 12, 'status' => 'approved', 'publish_at' => now(), 'captions' => $this->draft['captions'],
    ]);
    $pages = [
        $this->get($this->published.'/watch/'.$video->id),
        $this->actingAs($this->operator)->get($this->reviews.'/'.$video->id),
    ];
    foreach ($pages as $page) {
        $html = $page->assertOk()->getContent();
        expect(preg_match('/<track\b[^>]*kind="captions"[^>]*>/', $html, $track))->toBe(1);
        expect($track[0])->toContain('srclang="en"', 'src="');
        expect((bool) preg_match('/\sdefault\b/', $track[0]))->toBe($format === 'long');
    }
})->with(['short', 'long']);

it('lets customers and organizers discover business ideas and featured makers while only invited approved maker owners may publish', function () {
    $maker = $this->maker;
    Storage::fake('marketplace_video')->put('render.mp4', 'published video fixture');
    $create = fn ($title, $theme, $format) => MakerVideo::create(['maker_id' => $maker->id, 'title' => $title, 'theme' => $theme, 'format' => $format, 'source_path' => 'private/raw.mp4', 'source_type' => 'video/mp4', 'render_path' => 'render.mp4', 'duration' => 12, 'status' => 'approved', 'publish_at' => now()]);
    $start = $create('Starting a pottery studio', 'starting-a-business', 'long');
    $create('Pricing a first collection', 'starting-a-business', 'short');
    $create('Trimming the foot', 'behind-the-scenes', 'short');
    $create('A first collection', 'maker-showcases', 'long');
    $create('Unreleased workshop tour', 'behind-the-scenes', 'short')->update(['status' => 'review']);
    $create('Scheduled film', 'maker-showcases', 'long')->update(['publish_at' => now()->addDay()]);
    $this->get($this->published.'/')->assertOk()->assertSee('data-home-choices', false)
        ->assertSee('Starting a pottery studio')->assertSee('Trimming the foot')
        ->assertDontSee('Unreleased workshop tour')->assertDontSee('Scheduled film');
    $this->get($this->published.'/makers/'.$maker->slug)->assertOk()
        ->assertSee('Watch Starting a pottery studio')->assertSee('Watch Trimming the foot')
        ->assertDontSee('Unreleased workshop tour')->assertDontSee('Scheduled film');
    $url = $this->published.'/watch';
    $this->get($url)->assertOk()->assertSee('cinema-lead')->assertSee('cinema-shorts')->assertSee('Starting a pottery studio')->assertSee('Trimming the foot')
        ->assertDontSee('Scheduled film')->assertDontSee('Unreleased workshop tour');
    $this->get($url.'?q=Pilot%20maker')->assertOk()->assertSee('A first collection')->assertSee('Pricing a first collection')
        ->assertDontSee('Scheduled film')->assertDontSee('Unreleased workshop tour');
    $this->get($url.'?q=foot')->assertOk()->assertSee('Trimming the foot')->assertDontSee('Starting a pottery studio');
    $this->get($url.'?theme=starting-a-business&format=long')->assertOk()->assertSee('Starting a pottery studio')->assertDontSee('Pricing a first collection')->assertDontSee('Trimming the foot');
    $this->get($url.'?theme=behind-the-scenes&format=long')->assertOk()->assertSee('No videos match these filters');
    $this->get($url.'?maker='.$maker->slug)->assertOk()->assertSee('Watch '.$maker->name);
    $this->get($url.'/'.$start->id)->assertOk()->assertSee('Explore this maker’s business');
    $this->get($this->published.'/makers/'.$maker->slug)->assertOk()->assertSee('Watch '.$maker->name);
    $customer = Identity::create(['email' => 'customer@market.example.test', 'active' => true]);
    $this->actingAs($this->operator)->withSession(['marketplace_identity' => $customer->id])->get($url)->assertOk();
    mmEnableVideoMaker($maker);
    $this->get($this->studio.'/new')->assertForbidden();
    $this->post($this->studio, $this->draft)->assertForbidden();
    Membership::create(['maker_id' => $maker->id, 'identity_id' => $customer->id, 'active' => true, 'role' => 'organizer']);
    $this->post($this->studio, $this->draft)->assertForbidden();
    $maker->update(['status' => 'suspended']);
    $this->withSession(['marketplace_identity' => $this->identity->id])->get($this->studio.'/new')->assertForbidden();
    $this->post($this->studio, $this->draft)->assertForbidden();
    $this->get($url.'?maker='.$maker->slug)->assertNotFound();
});

function mmEnableVideoMaker(Maker $maker): void
{
    DB::table('marketplace_video_invitations')->insert(['maker_id' => $maker->id, 'created_at' => now(), 'updated_at' => now()]);
}

it('invites a maker, processes only the submitted revision, schedules review and protects private footage', function () {
    $this->withSession(['marketplace_identity' => $this->identity->id])->get($this->studio.'/new')->assertForbidden();
    $this->actingAs($this->operator)->post($this->reviews.'/invitations', ['maker_id' => $this->maker->id, 'action' => 'invite'])->assertRedirect();
    $this->get($this->studio.'/new')->assertOk()->assertSee('Upload a video');
    $this->post($this->studio, [...$this->draft, 'source' => UploadedFile::fake()->create('source.mp4', 20, 'video/mp4')])->assertSessionHasNoErrors()->assertRedirect();
    $video = MakerVideo::sole();
    $this->get($this->studio.'/'.$video->id)->assertOk()->assertSee('Processing');
    $this->get($this->published.'/watch/'.$video->id.'/film')->assertNotFound();
    $this->get($this->published.'/watch/'.$video->id.'/captions.vtt')->assertNotFound();
    Queue::assertPushed(RenderMarketplaceVideo::class, fn ($job) => $job->revision === 1 && $job->videoId === $video->id);
    $disk = Storage::disk('marketplace_video');
    $disk->assertExists($video->source_path);
    $renderer = Mockery::mock(MakerVideoRenderer::class);
    $renderer->shouldReceive('render')->once()->andReturnUsing(function ($video, $path) use ($disk) {
        $disk->put($path, 'approved trim');
        $disk->put($path.'.jpg', 'poster');

        return 12;
    });
    (new RenderMarketplaceVideo($video->id, 1))->handle($renderer);
    (new RenderMarketplaceVideo($video->id, 1))->handle($renderer);
    $this->get($this->reviews.'/'.$video->id)->assertOk()->assertSee('Approve publication');
    $this->post($this->reviews.'/'.$video->id.'/costs', ['minutes' => 90, 'cost' => '100.00'])->assertRedirect();
    $this->get($this->reviews)->assertOk()->assertSee('1 participating makers')->assertSee('1.5 team production hours')->assertSee('$100.00');
    $data = ['revision' => 1, 'action' => 'approve', 'publish_at' => now()->addDay()->setTimezone(config('marketplace.timezone'))->format('Y-m-d\TH:i')];
    $this->post($this->reviews.'/'.$video->id, $data)->assertSessionHasNoErrors()->assertRedirect();
    $this->get($this->published.'/watch/'.$video->id)->assertNotFound();
    $this->travel(2)->days();
    $this->get($this->published.'/watch')->assertOk()->assertSee($video->title);
    $this->get($this->published.'/watch/'.$video->id)->assertOk()->assertSee($video->title)->assertDontSee($video->source_path);
    $this->get($this->published.'/watch/'.$video->id.'/film')->assertOk()->assertHeader('Content-Type', 'video/mp4');
    $this->get($this->published.'/watch/'.$video->id.'/captions.vtt')->assertOk()->assertSee('The rim.');
    $this->withCookie(config('session.cookie'), session()->getId());
    $this->post($this->published.'/watch/'.$video->id.'/play')->assertNoContent();
    $this->post($this->published.'/watch/'.$video->id.'/play')->assertNoContent();
    expect($video->fresh()->views)->toBe(1);
    $this->post($this->studio.'/'.$video->id, [...$this->draft, 'revision' => 1, 'action' => 'draft'])->assertSessionHasNoErrors()->assertRedirect();
    $this->get($this->published.'/watch/'.$video->id.'/film')->assertNotFound();
    $this->post($this->reviews.'/'.$video->id, $data)->assertConflict();
    $this->post($this->studio.'/'.$video->id, [...$this->draft, 'revision' => 1])->assertConflict();
});

it('keeps local product previews and deferred store checks distinct in Studio, review and long videos', function () {
    $this->maker->update(['slug' => 'modern-forestry-nmeiji']);
    mmEnableVideoMaker($this->maker);
    $this->withSession(['marketplace_identity' => $this->identity->id])->get($this->studio.'/new')
        ->assertOk()->assertSee('Christmas Garland 16oz Cotton Wick · Product details')->assertDontSee('Lift Barrel');
    $draft = [...$this->draft, 'format' => 'long', 'action' => 'draft', 'source' => UploadedFile::fake()->create('film.mp4', 20, 'video/mp4')];
    $this->post($this->studio, [...$draft, 'tags' => [['key' => 'editorial:3']]])->assertSessionHasErrors('tags');
    $this->post($this->studio, [...$draft, 'tags' => [['key' => 'editorial:1', 'start' => 3]]])->assertSessionHasNoErrors();
    $film = MakerVideo::sole();
    $tag = $film->tags()->sole();
    $source = VideoCatalogSource::create(['maker_id' => $this->maker->id, 'provider' => 'shopify', 'reference' => 'candles.myshopify.com',
        'selections' => [123 => ['label' => 'Pine', 'variant' => '8 oz']]]);
    $external = $film->tags()->create(['product_key' => 'shopify:'.$source->id.':123', 'label' => 'Old name']);
    $film->update(['render_path' => 'render.mp4', 'status' => 'approved', 'publish_at' => now()]);
    $watch = $this->published.'/watch/'.$film->id;
    $this->get($watch)->assertOk()->assertSee('href="/shop/goods/modern-forestry-nmeiji/christmas-garland"', false)
        ->assertSee('href="#watch-product-'.$tag->id.'"', false)->assertSee('16oz Cotton Wick · $30.00')
        ->assertDontSee($watch.'/products/'.$tag->id)->assertSee('Pine')->assertSee('8 oz')->assertSee('Check availability')
        ->assertSee($watch.'/products/'.$external->id)->assertDontSee('candles.myshopify.com');
    $this->post($watch.'/products/'.$tag->id)->assertRedirect($watch)->assertSessionMissing('marketplace.video_tags');
    expect((int) $tag->fresh()->clicks)->toBe(0);
    $this->actingAs($this->operator)->get($this->reviews.'/'.$film->id)->assertOk()
        ->assertSee('Product details')->assertSee('Availability checked on request');
    Http::assertNothingSent();
});

it('hands a single made-to-order option to its authorized published seller without checkout, stock movement or sales attribution', function (): void {
    mmEnableVideoMaker($this->maker);
    $tenant = Tenant::create(['name' => 'Carolina Barrel Co.', 'slug' => 'carolina-barrel-co']);
    $this->maker->update(['tenant_id' => $tenant->id]);
    $settings = ['connected_renderer' => ConnectedWebsiteService::RENDERER];
    $site = TenantSite::create(['tenant_id' => $tenant->id, 'subdomain' => $tenant->slug, 'status' => 'published', 'public_enabled' => true, 'settings' => $settings]);
    $version = $site->siteVersions()->create(['tenant_id' => $tenant->id, 'version_number' => 1, 'status' => 'published', 'settings' => $settings]);
    $site->update(['published_site_version_id' => $version->id]);
    config(['tenancy.domains.canonical.base_domain' => 'theeverbranch.com', 'managed_website.public_render_enabled' => true, 'managed_website.editor_tenant_ids' => [$tenant->id]]);
    $this->mock(TenantModuleAccessResolver::class)->shouldReceive('canAccess')->with($tenant->id, 'managed_website')->andReturnTrue();
    $product = WebsiteProduct::create(['tenant_id' => $tenant->id, 'tenant_site_id' => $site->id, 'handle' => 'convertible-lift-barrel-bar', 'title' => 'Convertible Lift Barrel Bar', 'status' => 'active', 'product_type' => 'quote', 'track_inventory' => false]);
    $option = ['tenant_id' => $tenant->id, 'title' => 'Made to Order', 'price_cents' => 0, 'inventory_quantity' => 0, 'is_available' => true];
    $variant = $product->variants()->create($option);
    $key = 'everbranch:'.$site->id.':'.$variant->id;
    $catalog = app(MakerVideoCatalog::class);
    $manager = 'https://app.theeverbranch.test/marketplace/workspaces/'.$this->maker->id;
    $select = ['variant_id' => $variant->id, 'action' => 'add'];
    $this->actingAs($this->operator)->post($manager.'/video-variants', $select)->assertNotFound();
    expect($catalog->resolve($this->maker, $key))->toBeNull();
    $this->operator->tenants()->attach($tenant->id, ['role' => 'admin', 'membership_active' => true]);
    $this->get($manager)->assertOk()->assertSee('Convertible Lift Barrel Bar')->assertDontSee('Create marketplace draft');
    $this->post($manager.'/video-variants', $select)->assertRedirect()->assertSessionHasNoErrors();
    $destination = ConnectedWebsiteService::ORIGIN.'/products/convertible-lift-barrel-bar?variant='.$variant->id.'#order';
    expect($catalog->resolve($this->maker, $key))->toMatchArray(['available' => true, 'lane' => 'maker_quote', 'href' => $destination, 'price' => null])->not->toHaveKeys(['price_cents', 'listing_id']);
    $video = MakerVideo::create(['maker_id' => $this->maker->id, 'title' => 'Motorized lift', 'format' => 'short', 'source_path' => 'private/raw.mp4', 'source_type' => 'video/mp4', 'render_path' => 'render.mp4', 'status' => 'approved', 'publish_at' => now()]);
    $tag = $video->tags()->create(['product_key' => $key, 'label' => 'Convertible Lift Barrel Bar']);
    $player = $this->published.'/watch/'.$video->id;
    $this->get($player)->assertOk()->assertSee('Request a quote')->assertDontSee('$0.00');
    $this->post($player.'/products/'.$tag->id)->assertStatus(303)->assertRedirect($destination)->assertSessionMissing('marketplace.video_tags');
    expect($tag->fresh()->clicks)->toBe(1)->and($variant->fresh()->inventory_quantity)->toBe(0);
    $this->assertDatabaseCount('marketplace_orders', 0);
    $ordinarySlug = $this->maker->slug;
    $this->maker->update(['slug' => 'carolina-barrel-co-hrcgig']);
    $affiliateUrl = ConnectedWebsiteService::ORIGIN.'/products/convertible-lift-barrel-bar?variant='.$variant->id.'&ref=markets-and-makers#order';
    expect($catalog->resolve($this->maker, $key))->toMatchArray(['affiliate' => true, 'href' => $affiliateUrl]);
    $this->get($player)->assertOk()->assertSee('may earn a commission');
    $this->post($player.'/products/'.$tag->id)->assertRedirect($affiliateUrl)->assertSessionMissing('marketplace.video_tags');
    $this->assertDatabaseCount('marketplace_orders', 0);
    $this->maker->update(['slug' => $ordinarySlug]);
    expect($catalog->resolve($this->maker, $key))->toMatchArray(['affiliate' => false, 'href' => $destination]);
    $this->get($player)->assertOk()->assertDontSee('may earn a commission');
    $ambiguous = $product->variants()->create([...$option, 'title' => 'Another finish']);
    expect($catalog->resolve($this->maker, $key)['href'])->toBeNull();
    $this->post($manager.'/video-variants', $select)->assertUnprocessable();
    $ambiguous->update(['is_available' => false]);
    expect($catalog->resolve($this->maker, $key)['href'])->toBe($destination);
    $product->update(['handle' => 'other-destination']);
    $this->post($player.'/products/'.$tag->id)->assertRedirect($player);
    expect($tag->fresh()->clicks)->toBe(2);
    $product->update(['handle' => 'convertible-lift-barrel-bar', 'track_inventory' => true]);
    expect($catalog->resolve($this->maker, $key)['href'])->toBeNull();
    $product->update(['track_inventory' => false]);
    $site->update(['public_enabled' => false]);
    expect($catalog->resolve($this->maker, $key))->toBeNull();
    $site->update(['public_enabled' => true]);
    $version->update(['status' => 'draft']);
    expect($catalog->resolve($this->maker, $key)['href'])->toBeNull();
    $version->update(['status' => 'published']);
    $product->update(['product_type' => 'physical']);
    expect($catalog->resolve($this->maker, $key))->toBeNull();
    $product->update(['product_type' => 'quote']);
    $this->post($manager.'/video-variants', ['variant_id' => $variant->id, 'action' => 'remove'])->assertRedirect();
    expect($catalog->resolve($this->maker, $key))->toBeNull();
    $this->get($player)->assertOk()->assertSee('Currently unavailable');
});

it('rejects other makers products and drafts and prevents mismatched, disconnected and unavailable card redirects', function () {
    mmEnableVideoMaker($this->maker);
    $other = Maker::create(['name' => 'Neighbor', 'slug' => 'neighbor', 'city' => 'Easley', 'story' => 'Another maker.', 'status' => 'approved']);
    $foreign = Listing::create(['maker_id' => $other->id, 'slug' => 'other-cup', 'title' => 'Other cup', 'category' => 'Ceramics', 'description' => 'Cup', 'price_cents' => 2000, 'images' => [], 'status' => 'approved']);
    $this->withSession(['marketplace_identity' => $this->identity->id])->post($this->studio, [...$this->draft, 'source' => UploadedFile::fake()->create('source.mp4', 20, 'video/mp4'), 'tags' => [['key' => 'marketplace:'.$foreign->id]]])->assertSessionHasErrors('tags');
    $create = fn ($maker) => MakerVideo::create(['maker_id' => $maker->id, 'title' => 'Cup demo', 'format' => 'short', 'source_path' => 'private/raw.mp4', 'source_type' => 'video/mp4', 'render_path' => 'render.mp4', 'status' => 'approved', 'publish_at' => now()]);
    $video = $create($this->maker);
    $another = $create($other);
    $this->get($this->studio.'/'.$another->id)->assertNotFound();
    $this->get($this->studio.'/'.$another->id.'/source')->assertNotFound();
    $this->get($this->published.'/maker/'.$other->id.'/studio')->assertForbidden();
    $tag = $video->tags()->create(['product_key' => 'shopify:1:123', 'label' => 'Cup']);
    $url = $this->published.'/watch/'.$video->id.'/products/'.$tag->id;
    $this->post($this->published.'/watch/'.$another->id.'/products/'.$tag->id)->assertNotFound();
    $this->post($url)->assertRedirect($this->published.'/watch/'.$video->id);
    $this->get($this->published.'/watch/'.$video->id)->assertOk()->assertSee('Currently unavailable');
    $catalog = Mockery::mock(MakerVideoCatalog::class);
    $this->app->instance(MakerVideoCatalog::class, $catalog);
    $catalog->shouldReceive('resolve')->once()->andReturn(['available' => true, 'href' => 'https://maker.example/products/cup?variant=123', 'lane' => 'maker_store']);
    $this->post($url)->assertStatus(303)->assertRedirect($url)->assertSessionMissing('marketplace.video_tags');
    $catalog->shouldReceive('resolve')->once()->andReturn(['available' => true, 'href' => $this->published.'/products/cup', 'lane' => 'marketplace', 'listing_id' => 15]);
    $this->post($url)->assertStatus(303)->assertSessionHas('marketplace.video_tags.15', $tag->id);
    expect($tag->fresh()->clicks)->toBe(2);
    $this->maker->update(['status' => 'suspended']);
    $this->post($url)->assertNotFound();
    $this->get($this->published.'/watch/'.$video->id)->assertNotFound();
});

it('validates trim windows and outputs text-only cues with clip-relative timestamps', function () {
    $validator = new MakerVideoCaptions;
    expect($validator->normalize("WEBVTT\r\n\r\n1\r\n00:00:00.000 --> 00:00:02.500\r\n<c>hello</c>", 3))->toContain('&lt;c&gt;hello&lt;/c&gt;')
        ->and(fn () => $validator->normalize("WEBVTT\n\n00:00.000 --> 01:00.000\nToo late", 10))->toThrow(Illuminate\Validation\ValidationException::class);
    mmEnableVideoMaker($this->maker);
    $this->withSession(['marketplace_identity' => $this->identity->id])->post($this->studio, [...$this->draft, 'source' => UploadedFile::fake()->create('source.mp4', 20, 'video/mp4'), 'trim_end' => 2])->assertSessionHasErrors('trim_end');
    $this->post($this->studio, [...$this->draft, 'source' => UploadedFile::fake()->create('source.mp4', 20, 'video/mp4'), 'source_sha256' => str_repeat('a', 64)])->assertSessionHasErrors('source');
    expect(MakerVideo::count())->toBe(0);
});

it('renders only the selected seconds as H.264 with audio, a poster and no private title metadata', function () {
    $ffmpeg = config('marketplace.video_ffmpeg');
    $ffprobe = config('marketplace.video_ffprobe');
    $finder = new Symfony\Component\Process\ExecutableFinder;
    if (! $finder->find($ffmpeg) && ! is_file($ffmpeg) || ! $finder->find($ffprobe) && ! is_file($ffprobe)) {
        $this->markTestSkipped('This encoder integration requires FFmpeg and FFprobe.');
    }
    $disk = Storage::disk('marketplace_video');
    $source = 'source.mp4';
    (new Symfony\Component\Process\Process([$ffmpeg, '-y', '-v', 'error', '-f', 'lavfi', '-i', 'testsrc2=size=96x64:rate=24',
        '-f', 'lavfi', '-i', 'sine=frequency=440', '-t', '4', '-c:v', 'libx264', '-c:a', 'aac', '-metadata', 'title=Private recording title', $disk->path($source)]))->mustRun();
    $video = MakerVideo::create(['maker_id' => $this->maker->id, 'title' => 'Rendered cup demo', 'format' => 'short', 'source_path' => $source, 'source_type' => 'video/mp4', 'trim_start' => 1, 'trim_end' => 3, 'status' => 'processing', 'revision' => 1]);
    (new RenderMarketplaceVideo($video->id, 1))->handle(app(MakerVideoRenderer::class));
    $video->refresh();
    expect($video->status)->toBe('review')->and($video->duration)->toBe(2.0);
    $disk->assertExists([$video->render_path, $video->render_path.'.jpg']);
    $probe = new Symfony\Component\Process\Process([$ffprobe, '-v', 'error', '-show_entries', 'format=duration:format_tags=title:stream=codec_name', '-of', 'json', $disk->path($video->render_path)]);
    $info = json_decode($probe->mustRun()->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    expect((float) $info['format']['duration'])->toBeGreaterThanOrEqual(1.95)->toBeLessThanOrEqual(2.10)
        ->and(array_column($info['streams'], 'codec_name'))->toBe(['h264', 'aac'])
        ->and($info['format']['tags']['title'] ?? null)->toBeNull();

    // MediaRecorder WebM blobs can have neither a container duration nor an index.
    $stream = new Symfony\Component\Process\Process([$ffmpeg, '-v', 'error', '-i', $disk->path($source), '-map', '0:v:0', '-c:v', 'libvpx', '-f', 'webm', 'pipe:1']);
    $disk->put('camera.webm', $stream->mustRun()->getOutput());
    $video->update(['source_path' => 'camera.webm', 'source_type' => 'video/webm', 'revision' => 2, 'status' => 'processing']);
    (new RenderMarketplaceVideo($video->id, 2))->handle(app(MakerVideoRenderer::class));
    expect($video->fresh()->status)->toBe('review')->and($video->fresh()->duration)->toBe(2.0);
});

function mmVideoUploadParts(string $bytes): array
{
    $parts = str_split($bytes, \App\Services\Marketplace\MakerVideoUploads::CHUNK_BYTES);
    $hashes = array_map(fn ($part) => hash('sha256', $part), $parts);

    return [$parts, $hashes, ['size' => strlen($bytes), 'fingerprint' => hash('sha256', implode('', $hashes)), 'revision' => 0]];
}

it('saves a real video larger than the PHP file limit through private retryable one MiB requests', function () {
    mmEnableVideoMaker($this->maker);
    $this->withSession(['marketplace_identity' => $this->identity->id]);
    $bytes = file_get_contents(public_path('images/public-site/everbranch-studio-hero-loop.mp4')).pack('N', 1400008).'free'.str_repeat("\0", 1400000);
    [$parts, $hashes, $init] = mmVideoUploadParts($bytes);
    expect(strlen($bytes))->toBeGreaterThan(2 * 1024 ** 2);
    $token = (string) \Illuminate\Support\Str::uuid();
    $url = $this->studio.'/uploads/'.$token;
    $json = ['Accept' => 'application/json'];
    $this->postJson($url, $init)->assertOk()->assertJsonPath('next_index', 0);
    $send = fn ($i, $sum = null) => $this->post($url.'/parts/'.$i, [
        'part' => UploadedFile::fake()->createWithContent('part.bin', $parts[$i]), 'checksum' => $sum ?? $hashes[$i],
    ], $json);
    $send(1)->assertConflict();
    $send(0, str_repeat('0', 64))->assertUnprocessable();
    $this->call('POST', $url.'/parts/0', [], [], [], ['CONTENT_TYPE' => 'application/octet-stream',
        'HTTP_ACCEPT' => 'application/json', 'HTTP_X_CHUNK_SHA256' => $hashes[0]], $parts[0])->assertOk()->assertJsonPath('next_index', 1);
    $send(0)->assertOk()->assertJsonPath('next_index', 1);
    $send(0)->assertOk()->assertJsonPath('next_index', 1);
    $this->postJson($url, $init)->assertOk()->assertJsonPath('next_index', 1);
    $this->postJson($url.'/finish')->assertConflict();
    for ($i = 1; $i < count($parts); $i++) {
        $send($i)->assertOk()->assertJsonPath('next_index', $i + 1);
    }
    $this->postJson($url.'/finish')->assertOk()->assertJsonPath('state', 'ready');
    $this->postJson($url.'/finish')->assertOk()->assertJsonPath('state', 'ready');
    $form = [...$this->draft, 'source_upload_id' => $token, 'source_sha256' => hash('sha256', $bytes)];
    $this->post($this->studio, [...$form, 'title' => ''])->assertSessionHasErrors('title');
    $this->post($this->studio, [...$form, 'source_sha256' => str_repeat('0', 64)])->assertSessionHasErrors('source');
    expect(MakerVideo::count())->toBe(0);
    $this->post($this->studio, $form)->assertSessionHasNoErrors()->assertRedirect();
    $video = MakerVideo::sole();
    expect($video->revision)->toBe(1)->and($video->source_type)->toBe('video/mp4')
        ->and(hash('sha256', Storage::disk('marketplace_video')->get($video->source_path)))->toBe(hash('sha256', $bytes));
    Queue::assertPushed(RenderMarketplaceVideo::class, 1);
    Storage::disk('marketplace_video')->assertMissing('upload-staging/'.$this->maker->id.'/'.$token.'/data');
    $this->post($this->studio, $form)->assertRedirect($this->studio.'/'.$video->id)
        ->assertSessionHas('mm_video_draft_saved.scope', $this->identity->id.':'.$this->maker->id.':new:0');
    $this->get($this->studio.'/new')->assertRedirect($this->studio.'/'.$video->id);
    $this->get($this->studio.'/'.$video->id)
        ->assertOk()->assertSee('data-draft-saved="'.$this->identity->id.':'.$this->maker->id.':new:0"', false);
    expect(MakerVideo::count())->toBe(1)->and($video->fresh()->revision)->toBe(1);
    Queue::assertPushed(RenderMarketplaceVideo::class, 1);
});

it('rechecks canceled market tags when a video draft resumes and identifies an existing link as canceled', function () {
    mmEnableVideoMaker($this->maker);
    $market = \App\Models\Marketplace\Market::create([
        'name' => 'River Fair', 'slug' => 'river-fair', 'status' => 'published', 'address' => 'Market Street',
        'timezone' => 'America/New_York', 'starts_at' => now()->addDay(), 'ends_at' => now()->addDays(2), 'created_by' => $this->operator->id,
    ]);
    $this->withSession(['marketplace_identity' => $this->identity->id])
        ->get($this->studio.'/new')->assertOk()->assertSeeText('River Fair');
    $notices = app(\App\Services\Marketplace\MarketNotices::class);
    $notices->save('market:'.$market->id, $market->id, ['notice_type' => 'cancelled', 'notice_text' => 'Closed for storms.'], false);
    $this->get($this->studio.'/new')->assertOk()->assertDontSeeText('River Fair');
    $this->post($this->studio, [...$this->draft, 'action' => 'draft', 'market_id' => $market->id,
        'source' => UploadedFile::fake()->create('tour.mp4', 12, 'video/mp4')])->assertSessionHasErrors('market_id');
    expect(MakerVideo::count())->toBe(0);
    $tagged = new MakerVideo(['studio_options' => ['market_id' => $market->id]]);
    $label = fn () => \App\Services\Marketplace\WatchMarkets::forVideos(collect([$tagged]))->first()->first()['label'];
    expect($label())->toBe('River Fair · Canceled');
    $notices->save('market:'.$market->id, $market->id, [], true);
    expect($label())->toBe('River Fair');
    $this->get($this->studio.'/new')->assertOk()->assertSeeText('River Fair');
});

it('reopens a guest video editor only for the invited owner after sign-in', function (string $intent) {
    mmEnableVideoMaker($this->maker);
    $identity = $intent === 'different account'
        ? Identity::create(['email' => 'other-video@example.test', 'active' => true])
        : $this->identity;
    $password = 'local-only-test-password';
    \App\Models\Marketplace\IdentityFactor::create(['identity_id' => $identity->id, 'version' => 1,
        'password_hash' => \Illuminate\Support\Facades\Hash::make($password)]);
    $editor = $this->studio.'/new?format=long';
    $destination = ['role' => 'maker', 'maker' => $this->maker->slug];
    $this->get($editor)->assertRedirect(route('marketplace.public.account', $destination));
    if ($intent === 'expired') {
        $this->travel(31)->minutes();
    }
    $response = $this->post(route('marketplace.public.password.login'), $destination + ['email' => $identity->email, 'password' => $password]);
    $response->assertRedirect(match ($intent) {
        'matching' => $editor,
        'expired' => route('marketplace.public.maker.dashboard', $this->maker->id),
        'different account' => route('marketplace.public.sell'),
    })->assertSessionMissing('mm_video_editor');
    if ($intent === 'matching') {
        $this->get($editor)->assertOk()->assertSee('data-draft-scope="'.$identity->id.':'.$this->maker->id.':new:0"', false);
    } elseif ($intent === 'different account') {
        $this->get($editor)->assertForbidden();
    }
})->with(['matching', 'expired', 'different account']);

it('restricts staged maker video uploads by membership, invitation, file type, reservation and expiration', function () {
    [$parts, $hashes, $init] = mmVideoUploadParts(str_repeat('plain text ', 100));
    $token = (string) \Illuminate\Support\Str::uuid();
    $url = $this->studio.'/uploads/'.$token;
    $this->withSession(['marketplace_identity' => $this->identity->id])->postJson($url, $init)->assertForbidden();
    mmEnableVideoMaker($this->maker);
    $this->postJson($url, [...$init, 'size' => 3 * 1024 ** 3])->assertUnprocessable();
    $this->postJson($url, $init)->assertOk();
    $this->get($url)->assertNotFound();
    $other = Maker::create(['name' => 'Other', 'slug' => 'other-stage', 'city' => 'Easley', 'story' => 'Other maker.', 'status' => 'approved']);
    $identity = Identity::create(['email' => 'other-stage@example.test', 'active' => true]);
    Membership::create(['maker_id' => $other->id, 'identity_id' => $identity->id, 'active' => true, 'role' => 'owner']);
    mmEnableVideoMaker($other);
    $foreign = $this->published.'/maker/'.$other->id.'/studio/uploads/'.$token;
    $this->withSession(['marketplace_identity' => $identity->id])->postJson($url.'/finish')->assertForbidden();
    $this->postJson($foreign.'/finish')->assertNotFound();
    $this->post($this->published.'/maker/'.$other->id.'/studio', [...$this->draft, 'source_upload_id' => $token])->assertNotFound();
    $this->withSession(['marketplace_identity' => $this->identity->id])->post($url.'/parts/0', [
        'part' => UploadedFile::fake()->createWithContent('maker.mp4', $parts[0]), 'checksum' => $hashes[0],
    ], ['Accept' => 'application/json'])->assertOk();
    $this->postJson($url.'/finish')->assertUnprocessable()->assertJsonValidationErrors('source');
    for ($i = 0; $i < 2; $i++) {
        $this->postJson($this->studio.'/uploads/'.\Illuminate\Support\Str::uuid(), $init)->assertOk();
    }
    $next = $this->studio.'/uploads/'.\Illuminate\Support\Str::uuid();
    $this->postJson($next, $init)->assertStatus(429);
    $this->deleteJson($url)->assertOk();
    $this->postJson($next, $init)->assertOk();
    $this->travel(25)->hours();
    $this->postJson($next.'/finish')->assertGone();
    expect(app(\App\Services\Marketplace\MakerVideoUploads::class)->prune())->toBe(3);
    $this->postJson($next.'/finish')->assertNotFound();
});

it('preserves a draft when assembled bytes fail verification and binds a replacement ticket to its video and revision', function () {
    $bytes = file_get_contents(public_path('images/public-site/everbranch-studio-hero-loop.mp4'));
    [$parts, $hashes, $init] = mmVideoUploadParts($bytes);
    mmEnableVideoMaker($this->maker);
    $this->withSession(['marketplace_identity' => $this->identity->id])->post($this->studio, [
        ...$this->draft, 'action' => 'draft', 'source' => UploadedFile::fake()->create('first.mp4', 3, 'video/mp4'),
    ])->assertSessionHasNoErrors();
    $video = MakerVideo::sole();
    $token = (string) \Illuminate\Support\Str::uuid();
    $url = $this->studio.'/uploads/'.$token;
    $this->postJson($url, [...$init, 'video_id' => $video->id, 'revision' => 1])->assertOk();
    $this->postJson($url, $init)->assertConflict();
    foreach ($parts as $i => $part) {
        $this->post($url.'/parts/'.$i, ['part' => UploadedFile::fake()->createWithContent('part.bin', $part), 'checksum' => $hashes[$i]],
            ['Accept' => 'application/json'])->assertOk();
    }
    $this->postJson($url.'/finish')->assertOk();
    $this->post($this->studio, [...$this->draft, 'source_upload_id' => $token])->assertConflict();
    $path = 'upload-staging/'.$this->maker->id.'/'.$token.'/data';
    Storage::disk('marketplace_video')->put($path, 'broken');
    $this->post($this->studio.'/'.$video->id, [...$this->draft, 'revision' => 1, 'source_upload_id' => $token])->assertUnprocessable();
    expect($video->fresh()->revision)->toBe(1)->and($video->fresh()->source_path)->toBe($video->source_path);
    Storage::disk('marketplace_video')->put($path, $bytes);
    $this->post($this->studio.'/'.$video->id, [...$this->draft, 'action' => 'draft', 'revision' => 1, 'source_upload_id' => $token])->assertSessionHasNoErrors();
    expect($video->fresh()->revision)->toBe(2);
    Storage::disk('marketplace_video')->assertMissing($video->source_path);
});

it('receives owner video access requests without granting an invitation', function () {
    $this->get($this->published.'/sell')->assertOk()->assertSee('Watch the makers')->assertSee(route('marketplace.public.watch'));
    $this->post($this->studio.'/request-access')->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->identity->id]);
    $this->post($this->studio.'/request-access')->assertRedirect();
    $this->post($this->studio.'/request-access')->assertRedirect();
    expect($this->maker->fresh()->private_details['video_access_requested'])->toBeTrue()
        ->and(MakerVideo::invited($this->maker->id))->toBeFalse();
    $this->get($this->studio.'/new')->assertForbidden();
    mmEnableVideoMaker($this->maker);
    $this->get($this->studio.'/new?format=long')->assertOk()->assertViewHas('video', fn ($video) => $video->format === 'long');
});

it('isolates desktop grants by maker, revokes them and saves an approved export as one private draft', function () {
    mmEnableVideoMaker($this->maker);
    $id = $this->maker->id;
    $root = $this->published.'/studio-api/makers/'.$id;
    $this->getJson($root.'/account')->assertUnauthorized();
    $this->post($this->studio.'/connection')->assertForbidden();
    $key = $this->withSession(['marketplace_identity' => $this->identity->id])->post($this->studio.'/connection')->assertOk()->viewData('key');
    $this->getJson($root.'/account')->assertUnauthorized();
    $this->withToken($key)->getJson($root.'/account')->assertOk()->assertJsonPath('id', $id);
    $other = Maker::create(['name' => 'Other channel', 'slug' => 'other-channel', 'city' => 'Easley', 'story' => 'A second maker.', 'status' => 'approved']);
    $this->withToken($key)->getJson($this->published.'/studio-api/makers/'.$other->id.'/account')->assertUnauthorized();
    $uuid = (string) \Illuminate\Support\Str::uuid();
    $video = pack('N', 24).'ftypisom'.pack('N', 512).'isomiso2avc1'.str_repeat("\0", 1100);
    $sha = hash('sha256', $video);
    $this->postJson($root.'/uploads/'.$uuid, ['size' => strlen($video), 'fingerprint' => hash('sha256', $sha), 'revision' => 0])->assertOk();
    $this->post($root.'/uploads/'.$uuid.'/parts/0', ['part' => UploadedFile::fake()->createWithContent('part.bin', $video), 'checksum' => $sha])->assertOk();
    $this->postJson($root.'/uploads/'.$uuid.'/finish')->assertOk();
    $payload = [...$this->draft, 'source_upload_id' => $uuid, 'source_sha256' => $sha];
    $this->postJson($root.'/drafts', [...$payload, 'delivery' => 'review'])->assertForbidden();
    $this->postJson($root.'/drafts', [...$payload, 'delivery' => 'public'])->assertForbidden();
    $first = $this->postJson($root.'/drafts', $payload)->assertOk()->json('id');
    $this->postJson($root.'/drafts', $payload)->assertOk()->assertJsonPath('id', $first);
    expect(MakerVideo::sole()->status)->toBe('draft');
    $this->withSession(['marketplace_identity' => $this->identity->id])->post($this->studio.'/connection', ['revoke' => true])->assertOk();
    $this->getJson($root.'/account')->assertUnauthorized();
});

it('publishes only an explicitly requested cut from a still trusted maker', function (bool $revoke) {
    $id = $this->maker->id;
    mmEnableVideoMaker($this->maker);
    $this->withSession(['marketplace_identity' => $this->identity->id]);
    $publicCut = [...$this->draft, 'action' => 'publish', 'source' => UploadedFile::fake()->create('cut.mp4', 16, 'video/mp4')];
    $this->post($this->studio, $publicCut)->assertForbidden();
    $this->actingAs($this->operator)->post($this->reviews.'/invitations', ['maker_id' => $id, 'action' => 'trust'])->assertRedirect();
    $this->get($this->studio.'/new')->assertSee('Publish now');
    $this->post($this->studio, $publicCut)->assertSessionHasNoErrors()->assertRedirect();
    $video = MakerVideo::sole();
    $queued = Queue::pushed(RenderMarketplaceVideo::class)->sole();
    expect($queued->trustVersion)->toBe($this->maker->fresh()->videoTrustVersion());
    if ($revoke) {
        $this->post($this->reviews.'/invitations', ['maker_id' => $id, 'action' => 'untrust'])->assertRedirect();
        $this->post($this->reviews.'/invitations', ['maker_id' => $id, 'action' => 'trust'])->assertRedirect();
    }
    $renderer = Mockery::mock(MakerVideoRenderer::class);
    $renderer->shouldReceive('render')->once()->andReturn(8.0);
    $queued->handle($renderer);
    expect($video->fresh()->status)->toBe($revoke ? 'review' : 'approved')
        ->and(MakerVideo::published()->whereKey($video->id)->exists())->toBe(! $revoke);
})->with([true, false]);

it('requires an explicit grant to submit desktop videos for editorial review', function () {
    mmEnableVideoMaker($this->maker);
    $id = $this->maker->id;
    $root = $this->published.'/studio-api/makers/'.$id;
    $result = $this->withSession(['marketplace_identity' => $this->identity->id])
        ->post($this->studio.'/connection', ['submit_for_review' => '1'])->assertOk();
    $this->withToken($result->viewData('key'))->getJson($root.'/account')->assertOk()->assertJsonPath('canSubmitForReview', true);
    $uuid = (string) \Illuminate\Support\Str::uuid();
    $video = pack('N', 24).'ftypisom'.pack('N', 512).'isomiso2avc1'.str_repeat("\0", 1100);
    $sha = hash('sha256', $video);
    $this->postJson($root.'/uploads/'.$uuid, ['size' => strlen($video), 'fingerprint' => hash('sha256', $sha), 'revision' => 0])->assertOk();
    $this->post($root.'/uploads/'.$uuid.'/parts/0', ['part' => UploadedFile::fake()->createWithContent('part.bin', $video), 'checksum' => $sha])->assertOk();
    $this->postJson($root.'/uploads/'.$uuid.'/finish')->assertOk();
    \Illuminate\Support\Facades\Queue::fake();
    $payload = [...$this->draft, 'source_upload_id' => $uuid, 'source_sha256' => $sha, 'delivery' => 'review'];
    $first = $this->postJson($root.'/drafts', $payload)->assertOk()->assertJsonPath('status', 'processing')->json('id');
    $this->postJson($root.'/drafts', $payload)->assertOk()->assertJsonPath('id', $first);
    expect(MakerVideo::sole()->status)->toBe('processing');
    $this->get($this->published.'/watch/'.$first)->assertNotFound();
});

it('shows only independently verified public YouTube live video for its maker and never starts a second live input', function () {
    $channel = 'UCbzQ9XZQutOW1ufaeD0tPFg';
    config(['marketplace.youtube_read_key' => 'fixture-read', 'marketplace.stream_token' => '', 'marketplace.maker_youtube_channels' => [$this->maker->slug => $channel]]);
    mmEnableVideoMaker($this->maker);
    $id = $this->maker->id;
    $key = $this->withSession(['marketplace_identity' => $this->identity->id])->post($this->studio.'/connection')->assertOk()->viewData('key');
    $api = $this->published.'/studio-api/makers/'.$id;
    $session = (string) \Illuminate\Support\Str::uuid();
    $live = $api.'/live/'.$session;
    $watch = $this->published.'/watch';
    $player = $watch.'/live/'.$session.'/player';
    $video = 'Abc0123_xYz';
    $item = ['id' => $video, 'snippet' => ['channelId' => $channel, 'liveBroadcastContent' => 'live', 'title' => 'Candle workshop'],
        'status' => ['privacyStatus' => 'public', 'embeddable' => true], 'liveStreamingDetails' => ['actualStartTime' => now()->toIso8601String()]];
    Http::fake(function ($req) use (&$item, $video) {
        expect($req->method())->toBe('GET')->and(strtok($req->url(), '?'))->toBe('https://www.googleapis.com/youtube/v3/videos')
            ->and($req['id'])->toBe($video)->and($req->hasHeader('X-Goog-Api-Key', 'fixture-read'))->toBeTrue();

        return Http::response(['items' => [$item]]);
    });

    $this->postJson($live.'/youtube', ['video' => $video])->assertUnauthorized();
    $this->withToken($key)->getJson($api.'/account')->assertOk()->assertJsonPath('liveEnabled', false)->assertJsonPath('youtubeChannel', $channel);
    $this->postJson($live.'/youtube', ['video' => 'not a video ID'])->assertUnprocessable();
    $this->postJson($live.'/youtube', ['video' => $video])->assertOk()->assertJsonPath('live', true);
    $this->postJson($live.'/youtube', ['video' => $video])->assertOk();
    $this->get($watch.'/live')->assertOk()->assertSee('/watch/live/'.$session);
    $this->get($watch)->assertOk()->assertDontSee('/watch/live/'.$session);
    $this->get($this->published.'/makers/'.$this->maker->slug)->assertSee('/watch/live/'.$session);
    $other = Maker::create(['slug' => 'unselected', 'name' => 'Unselected maker', 'city' => 'Easley', 'story' => 'Fixture', 'status' => 'approved']);
    $this->get($this->published.'/makers/'.$other->slug)->assertDontSee('/watch/live/'.$session);
    $this->get($player)->assertRedirect('https://www.youtube.com/watch?v='.$video)->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    $this->get($player)->assertRedirect();
    Http::assertSentCount(1);
    $this->postJson($live.'/youtube', ['video' => 'OtherVid123'])->assertConflict();
    $this->postJson($live.'/pulse')->assertConflict();
    $this->travel(46)->seconds();
    $this->get($player)->assertNotFound();
    $item['liveStreamingDetails']['actualEndTime'] = now()->toIso8601String();
    $this->postJson($live.'/youtube', ['video' => $video])->assertOk()->assertJsonPath('live', false);
    $this->get($watch.'/live')->assertDontSee('/watch/live/'.$session)->assertSeeText('No makers are live right now.');
    $this->postJson($live.'/end')->assertOk();
    $this->postJson($live.'/end')->assertOk();
    $this->postJson($live.'/youtube', ['video' => $video])->assertConflict();
    Http::assertSentCount(2);
});

it('keeps a nonqualifying YouTube broadcast off the maker page', function (string $field, mixed $value) {
    $channel = 'UCbzQ9XZQutOW1ufaeD0tPFg';
    config(['marketplace.youtube_read_key' => 'fixture-read', 'marketplace.maker_youtube_channels' => [$this->maker->slug => $channel]]);
    mmEnableVideoMaker($this->maker);
    $key = $this->withSession(['marketplace_identity' => $this->identity->id])->post($this->studio.'/connection')->assertOk()->viewData('key');
    $video = 'Abc0123_xYz';
    $item = ['id' => $video, 'snippet' => ['channelId' => $channel, 'liveBroadcastContent' => 'live', 'title' => 'Workshop'],
        'status' => ['privacyStatus' => 'public', 'embeddable' => true], 'liveStreamingDetails' => ['actualStartTime' => now()->toIso8601String()]];
    data_set($item, $field, $value);
    Http::fake(['https://www.googleapis.com/youtube/v3/videos*' => Http::response(['items' => [$item]])]);
    $session = (string) \Illuminate\Support\Str::uuid();
    $this->withToken($key)->postJson($this->published.'/studio-api/makers/'.$this->maker->id.'/live/'.$session.'/youtube', ['video' => $video])
        ->assertOk()->assertJsonPath('live', false);
    $this->get($this->published.'/watch/live/'.$session.'/player')->assertNotFound();
})->with([
    'wrong channel' => ['snippet.channelId', 'UCNJuXn9vM_HesY3SscsY1jw'], 'unlisted' => ['status.privacyStatus', 'unlisted'],
    'private' => ['status.privacyStatus', 'private'], 'embed disabled' => ['status.embeddable', false],
    'upcoming' => ['snippet.liveBroadcastContent', 'upcoming'], 'never started' => ['liveStreamingDetails.actualStartTime', null],
    'ended' => ['liveStreamingDetails.actualEndTime', '2026-01-01T02:00:00Z'],
]);

it('sends one Cloudflare input to the chosen maker pages and takes the player down when the show ends', function () {
    config(['marketplace.stream_account' => str_repeat('a', 32), 'marketplace.stream_token' => 'fixture']);
    $other = Maker::create(['name' => 'Second maker', 'slug' => 'second-maker', 'city' => 'Easley', 'story' => 'Studio', 'status' => 'approved']);
    Membership::create(['maker_id' => $other->id, 'identity_id' => $this->identity->id, 'role' => 'owner', 'active' => true]);
    $grants = [];
    foreach ([$this->maker, $other] as $maker) {
        mmEnableVideoMaker($maker);
        $grants[$maker->id] = $this->withSession(['marketplace_identity' => $this->identity->id])->post($this->published.'/maker/'.$maker->id.'/studio/connection')->assertOk()->viewData('key');
    }
    $uid = str_repeat('b', 32);
    $input = ['uid' => $uid, 'status' => 'connected', 'recording' => ['requireSignedURLs' => true],
        'playback' => ['hls' => 'https://customer-fixture.cloudflarestream.com/film/manifest/video.m3u8'],
        'rtmps' => ['url' => 'rtmps://live.cloudflare.com/live/', 'streamKey' => 'fixture-key']];
    Http::fake(fn ($r) => Http::response(['success' => true, 'result' => str_ends_with($r->url(), '/token') ? ['token' => 'signed.test.value'] : $input]));
    $session = (string) \Illuminate\Support\Str::uuid();
    $live = $this->published.'/studio-api/makers/'.$this->maker->id.'/live/'.$session;
    $this->withToken($grants[$this->maker->id]);
    $this->postJson($live, ['title' => 'Workshop', 'grants' => [$this->maker->id => $grants[$this->maker->id], $other->id => str_repeat('f', 64)]])->assertForbidden();
    $this->postJson($live, ['title' => 'Workshop', 'grants' => $grants])->assertOk();
    $this->postJson($live, ['title' => 'Workshop', 'grants' => $grants])->assertOk();
    Http::assertSentCount(2);
    $this->get($this->published.'/watch/live')->assertDontSee('/watch/live/'.$session);
    Http::assertSent(fn ($request) => $request->method() === 'POST' && $request->hasHeader('Idempotency-Key', 'studio-'.$this->maker->id.'-'.$session));
    $this->postJson($live.'/pulse')->assertOk()->assertJsonPath('live', true);
    foreach ([$this->maker, $other] as $maker) {
        $this->get($this->published.'/makers/'.$maker->slug)->assertOk()->assertSee('/watch/live/'.$session)->assertDontSee('fixture-key');
    }
    $player = $this->published.'/watch/live/'.$session.'/player';
    $this->get($player)->assertRedirect('https://customer-fixture.cloudflarestream.com/signed.test.value/iframe');
    $this->postJson($live.'/end')->assertOk();
    $this->get($player)->assertNotFound();
    $this->get($this->published.'/watch/live')->assertDontSee('/watch/live/'.$session);
});

it('renders an invited maker upload on the dedicated worker and serves the reviewed film and poster', function () {
    $finder = new \Symfony\Component\Process\ExecutableFinder;
    $ffmpeg = config('marketplace.video_ffmpeg');
    $ffprobe = config('marketplace.video_ffprobe');
    if ((! is_file($ffmpeg) && ! $finder->find($ffmpeg)) || (! is_file($ffprobe) && ! $finder->find($ffprobe))) {
        $this->markTestSkipped('Set MARKETPLACE_VIDEO_FFMPEG and MARKETPLACE_VIDEO_FFPROBE to exercise the real media tools.');
    }
    Queue::swap(Queue::getFacadeRoot()->queue);
    config(['queue.connections.maker_video.after_commit' => false]);
    $disk = Storage::disk('marketplace_video');
    $source = $disk->path('studio-test.mp4');
    (new \Symfony\Component\Process\Process([$ffmpeg, '-v', 'error', '-y', '-f', 'lavfi', '-i', 'color=c=blue:s=160x120:d=3', '-c:v', 'libx264', $source]))->mustRun();
    mmEnableVideoMaker($this->maker);
    $this->withSession(['marketplace_identity' => $this->identity->id])->post($this->studio, [
        ...$this->draft, 'trim_start' => 0, 'trim_end' => 2,
        'source' => new UploadedFile($source, 'studio.mp4', 'video/mp4', null, true),
    ])->assertSessionHasNoErrors()->assertRedirect();

    $video = MakerVideo::sole();
    expect($video->status)->toBe('processing');
    $this->artisan('queue:work', ['connection' => 'maker_video', '--queue' => 'maker-video', '--once' => true, '--tries' => 1])->assertExitCode(0);
    expect($video->refresh()->status)->toBe('review')->and((float) $video->duration)->toBe(2.0);
    $disk->assertExists([$video->render_path, $video->render_path.'.jpg']);
    $watch = $this->published.'/watch/'.$video->id;
    $this->get($watch.'/film')->assertNotFound();
    $this->actingAs($this->operator)->post($this->reviews.'/'.$video->id, [
        'revision' => 1, 'action' => 'approve', 'publish_at' => now()->subMinute()->timezone(config('marketplace.timezone'))->format('Y-m-d\TH:i'),
    ])->assertSessionHasNoErrors()->assertRedirect();
    $this->get($watch)->assertOk()->assertSee($video->title);
    $this->get($watch.'/film')->assertOk()->assertHeader('Content-Type', 'video/mp4');
    $this->get($watch.'/poster.jpg')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
});

it('requires the pilot maker to confirm content rights and keeps an untrusted upload in review', function () {
    config(['marketplace.seller_checks' => true]);
    mmEnableVideoMaker($this->maker);
    $this->withSession(['marketplace_identity' => $this->identity->id]);
    $cut = [...$this->draft, 'source' => UploadedFile::fake()->create('review.mp4', 16, 'video/mp4')];
    $this->post($this->studio, $cut)->assertSessionHasErrors('rights');
    $this->post($this->studio, [...$cut, 'rights' => 1, 'action' => 'publish'])->assertForbidden();
    $this->post($this->studio, [...$cut, 'rights' => 1])->assertSessionHasNoErrors()->assertRedirect();
    $video = MakerVideo::sole();
    expect($video->studio_options['rights_confirmed_at'])->toBeString()
        ->and($video->status)->toBe('processing')->and(Queue::pushed(RenderMarketplaceVideo::class)->sole()->trustVersion)->toBeNull();
});
