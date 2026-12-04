<?php

use App\Services\Shipping\PlatformRateAccount;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

it('atomically provisions and rotates an encrypted credential for platform estimates', function () {
    $dir = sys_get_temp_dir().'/packing-account-'.Str::uuid();
    $file = $dir.'/packing.key';
    $account = new PlatformRateAccount($file);
    try {
        expect($account->credentials())->toBeNull();
        $first = 'example_production_fake_key_one';
        $account->save($first);
        $fingerprint = $account->credentials()['fingerprint'];
        expect(file_get_contents($file))->not->toContain($first)
            ->and(fileperms($file) & 0777)->toBe(0600)
            ->and($account->credentials())->toMatchArray(['key' => $first, 'label' => 'Evergrove']);
        $account->save('example_production_fake_key_two');
        expect($account->credentials()['fingerprint'])->not->toBe($fingerprint);
        expect(fn () => $account->save('EZTK_fake_for_validation_only'))->toThrow(InvalidArgumentException::class);
        file_put_contents($file, 'unreadable encrypted payload');
        expect($account->credentials())->toBeNull();
    } finally {
        File::deleteDirectory($dir);
    }
});
