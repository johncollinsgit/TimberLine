<?php

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Operation;
use App\Services\Marketplace\MarketBranding;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

it('keeps venue branding separate from individual dates and returns to built-in defaults on reset', function () {
    $brand = app(MarketBranding::class);
    $venue = 'venue:travelers-rest-farmers-market';
    $stock = $brand->get($venue, '#282F5F', '/images/marketplace/tr/logo.jpg');
    expect($stock)->toMatchArray(['color' => '#282f5f', 'logo' => '/images/marketplace/tr/logo.jpg', 'source_id' => null, 'custom' => false, 'about' => '', 'revision' => '']);
    $brand->save($venue, 1, ['color' => '#AAC355', 'about' => '  Meet us in the pavilion. ', 'revision' => null], userId: 4);
    $brand->save('market:1', 1, ['color' => '#abcdef'], identityId: 9);
    expect($brand->get($venue))->toMatchArray(['color' => '#aac355', 'about' => 'Meet us in the pavilion.', 'source_id' => 1, 'custom' => true])
        ->and($brand->get('market:1')['color'])->toBe('#abcdef')
        ->and($brand->get('market:2')['custom'])->toBeFalse()
        ->and($brand->get('venue:another-market')['custom'])->toBeFalse()
        ->and(Operation::first()->getRawOriginal('payload'))->not->toContain('Meet us', 'aac355')
        ->and(Audit::first()->actor_user_id)->toBe(4);
    $brand->save($venue, 3, ['about' => null], identityId: 9);
    expect($brand->get($venue))->toMatchArray(['color' => '#aac355', 'source_id' => 3, 'about' => '']);
    $brand->save($venue, 3, ['reset' => '1'], userId: 4);
    expect($brand->get($venue, '#282F5F', '/images/marketplace/tr/logo.jpg'))->toBe($stock)
        ->and($brand->get('market:1')['color'])->toBe('#abcdef')
        ->and(Audit::where('action', 'market.branding_reset')->sole()->subject_id)->toBe(3)
        ->and(Audit::where('identity_id', 9)->count())->toBe(2);
});

it('isolates operator branding for venues with no date and guards against mismatched stored keys', function () {
    $brand = app(MarketBranding::class);
    $first = 'venue:ridge-market';
    $second = 'venue:park-market';
    $brand->save($first, 0, ['about' => 'Open year round.'], userId: 42);
    $brand->save($second, 0, ['about' => 'Saturdays only.'], userId: 42);
    expect($brand->get($first))->toMatchArray(['source_id' => 0, 'about' => 'Open year round.'])
        ->and($brand->get($second)['about'])->toBe('Saturdays only.')
        ->and(fn () => $brand->save('market:123', 0, ['color' => '#123444'], userId: 42))->toThrow(HttpException::class);
    $brand->save($first, 0, ['reset' => '1'], userId: 42);
    expect($brand->get($first)['custom'])->toBeFalse()
        ->and($brand->get($second)['about'])->toBe('Saturdays only.');
    $row = Operation::sole();
    $row->update(['payload' => [...$row->payload, 'key' => $first]]);
    expect($brand->get($second)['custom'])->toBeFalse()
        ->and(fn () => $brand->save($second, 0, ['reset' => 1], userId: 42))->toThrow(HttpException::class)
        ->and(Operation::count())->toBe(1);
});

it('keeps only resized transparent pixels, drops extra upload bytes and supports explicit removal', function () {
    $brand = app(MarketBranding::class);
    $picture = imagecreatetruecolor(800, 400);
    imagealphablending($picture, false);
    imagesavealpha($picture, true);
    imagefill($picture, 0, 0, imagecolorallocatealpha($picture, 255, 0, 0, 127));
    imagefilledrectangle($picture, 400, 0, 799, 399, imagecolorallocate($picture, 0, 0, 255));
    ob_start();
    imagepng($picture);
    $file = UploadedFile::fake()->createWithContent('logo.png', ob_get_clean().'metadata-marker');
    $brand->save('market:3', 3, ['logo' => $file], identityId: 1);
    $current = $brand->get('market:3');
    expect($current['logo'])->toStartWith('data:image/png;base64,')->and($current['has_logo'])->toBeTrue();
    $png = base64_decode(explode(',', $current['logo'])[1], true);
    $image = imagecreatefromstring($png);
    expect($png)->not->toContain('metadata-marker')
        ->and(strlen($png))->toBeLessThanOrEqual(160 * 1024)
        ->and(imagesx($image))->toBe(384)
        ->and(imagesy($image))->toBe(192)
        ->and(imagecolorat($image, 2, 2) >> 24)->toBe(127)
        ->and(imagecolorat($image, 380, 2))->toBe(255)
        ->and(Audit::sole()->details)->toBe(['key' => 'market:3', 'has_logo' => true]);
    $brand->save('market:3', 3, ['color' => '#123456'], identityId: 1);
    expect($brand->get('market:3')['logo'])->toBe($current['logo']);
    $brand->save('market:3', 3, ['remove_logo' => '1'], identityId: 1);
    expect($brand->get('market:3'))->toMatchArray(['color' => '#123456', 'has_logo' => false, 'logo' => null]);
});

it('rejects invalid inputs and a stale or mismatched edit without changing the existing branding', function () {
    $brand = app(MarketBranding::class);
    $key = 'market:10';
    $save = fn ($inputs) => $brand->save($key, 10, $inputs, identityId: 1);
    $save(['color' => '#232888', 'logo' => UploadedFile::fake()->image('sample.jpg')]);
    $before = $brand->get($key);
    foreach ([
        ['logo' => UploadedFile::fake()->createWithContent('fake.png', '<svg onload="alert(1)"></svg>')],
        ['logo' => UploadedFile::fake()->image('x.gif')],
        ['logo' => UploadedFile::fake()->image('logo.png')->size(3073)],
        ['logo' => UploadedFile::fake()->image('logo.png'), 'remove_logo' => '1'],
        ['color' => 'red'], ['color' => '#abcdef; display:none'], ['color' => "#abc123\n"],
        ['about' => '<script>value</script>'], ['about' => str_repeat('x', 601)],
        ['revision' => null], ['revision' => (string) Str::uuid(), 'reset' => '1'],
    ] as $invalid) {
        expect(fn () => $save($invalid))->toThrow(ValidationException::class);
    }
    expect(fn () => $brand->save($key, 11, ['reset' => 1], identityId: 1))->toThrow(HttpException::class)
        ->and(fn () => $brand->save($key, 10, ['reset' => 1]))->toThrow(HttpException::class)
        ->and(fn () => $brand->get('market:10abc'))->toThrow(HttpException::class)
        ->and($brand->get($key))->toBe($before)
        ->and(Audit::count())->toBe(1);
    $save(['color' => '#330011', 'revision' => $before['revision']]);
    expect($brand->get($key)['revision'])->not->toBe($before['revision']);
});

it('ensures accessible button and heading contrast for dark, pale and midtone market colors', function () {
    $brightness = function ($hex) {
        [$r, $g, $b] = array_map(function ($part) {
            $x = hexdec($part) / 255;

            return $x <= 0.04045 ? $x / 12.92 : (($x + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($hex, 1), 2));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b + 0.05;
    };
    foreach (['#ffffff', '#000000', '#d8fa83', '#ff7f00', '#777777', '#787878', '#666666', '#13392b', '#0000ee'] as $color) {
        $palette = app(MarketBranding::class)->palette($color);
        $button = $brightness($palette['on_color']) / $brightness($palette['color']);
        expect(max($button, 1 / $button))->toBeGreaterThanOrEqual(4.5)
            ->and($brightness($palette['tint']) / $brightness($palette['ink']))->toBeGreaterThanOrEqual(4.5);
    }
});

it('stores a plain display name independently of canonical event data and other market pages', function () {
    $brand = app(MarketBranding::class);
    $key = 'market:24';
    $save = fn ($input) => $brand->save($key, 24, $input, identityId: 7);
    expect($brand->get($key)['display_name'])->toBe('');
    $brand->save('venue:river-park', 0, ['display_name' => 'River Park'], userId: 3);
    $save(['display_name' => "  Saturday\t  Art \n & Clay  ", 'color' => '#234560']);
    $save(['about' => 'A neighborhood tradition.']);
    expect($brand->get($key)['display_name'])->toBe('Saturday Art & Clay')
        ->and($brand->get('market:23')['display_name'])->toBe('')
        ->and($brand->get('venue:river-park')['display_name'])->toBe('River Park');
    foreach (['<strong>Booths</strong>', str_repeat('a', 101), ['admin']] as $bad) {
        expect(fn () => $save(['display_name' => $bad]))->toThrow(ValidationException::class);
    }
    expect($brand->get($key)['display_name'])->toBe('Saturday Art & Clay');
    foreach (['  ', null, ''] as $blank) {
        $save(['display_name' => str_repeat('x', 100)]);
        $save(['display_name' => $blank]);
        expect($brand->get($key))->toMatchArray(['display_name' => '', 'color' => '#234560']);
    }
    $save(['display_name' => 'Ceramics weekend']);
    $save(['reset' => '1']);
    expect($brand->get($key)['display_name'])->toBe('')
        ->and($brand->get('venue:river-park')['display_name'])->toBe('River Park');
});

it('lists only saved date designs for the supplied IDs in bounded batches', function () {
    $brand = app(MarketBranding::class);
    expect($brand->customDates([]))->toBe([]);
    foreach ([1, 4, 7, 503, 799] as $id) {
        $brand->save('market:'.$id, $id, ['display_name' => 'Event '.$id], identityId: 7);
    }
    $brand->save('venue:shared', 2, ['display_name' => 'Shared venue'], userId: 1);
    Operation::where('subject_id', 4)->update(['status' => 'draft']);
    Operation::where('subject_id', 7)->update(['kind' => 'market_follow']);
    expect($brand->customDates([null, 0, -1, 'venue:shared', '503', 1, 1, 2, 4, 7]))->toBe([503, 1])
        ->and($brand->customDates(range(1, 600)))->toBe([1, 503]);
    $brand->save('market:503', 503, ['reset' => 1], identityId: 7);
    expect($brand->customDates([503, 2]))->toBe([]);
});
