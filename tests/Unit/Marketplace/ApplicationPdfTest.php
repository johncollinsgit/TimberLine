<?php

use App\Services\Marketplace\ApplicationPdf;
use App\Services\Marketplace\ApplicationQuestionMapper;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

uses(Tests\TestCase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    config(['marketplace_applications.ai_key' => 'fake-test-token']);
});

it('leaves the maker a manual draft when a PDF cannot be inspected and never sends it to AI', function () {
    config(['marketplace_applications.python' => base_path('missing-interpreter')]);
    $pdf = app(ApplicationPdf::class);
    foreach (['not a pdf', '%PDF-invalid', '%PDF-'.str_repeat('0', 5242880)] as $blank) {
        $map = $pdf->inspect($blank, true);
        expect($map['fields'])->toBe([])->and($map['fillable'])->toBeFalse()
            ->and($map['warning'])->toContain('manually')->and($map['ai'])->toBeFalse();
    }
    expect(fn () => $pdf->fill('%PDF-invalid', ['unknown' => 'Private answer']))->toThrow(ValidationException::class);
    Http::assertNothingSent();
});

it('matches familiar questions locally and sends only eligible label text and no draft identifiers', function () {
    $mapper = app(ApplicationQuestionMapper::class);
    expect($mapper->local('Company name:'))->toBe('name')
        ->and($mapper->local('City, state, ZIP'))->toBeNull()
        ->and($mapper->local('Sign your name'))->toBeNull();
    Http::fake(['api.openai.com/*' => Http::response([
        'status' => 'completed', 'output' => [['type' => 'message', 'content' => [[
            'type' => 'output_text', 'text' => '{"matches":[{"index":0,"key":"products"}]}',
        ]]]],
    ])]);
    $matches = $mapper->suggest([
        'secret-id' => 'What goods will you sell?',
        'contact' => 'Shop owner email', 'private-address' => 'Business address',
        'credential' => 'Account password', 'signature' => 'Sign to sell',
        'private-link' => 'Business https://example.test/secret',
        'receipt' => 'Receipt for products', 'malformed' => ['answer' => 'Private'],
    ]);
    expect($matches)->toBe(['secret-id' => 'products']);
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.openai.com/v1/responses'
        && $request['store'] === false && $request['input'] === '["What goods will you sell?"]'
        && $request['text']['format']['strict'] === true && ! isset($request['tools']));
});

it('uses no provider for disabled or private questions', function () {
    $mapper = app(ApplicationQuestionMapper::class);
    expect($mapper->suggest(['a' => 'Card number for booth fee']))->toBe([]);
    config(['marketplace_applications.ai_key' => null]);
    expect($mapper->suggest(['a' => 'What goods will you sell?']))->toBe([]);
    Http::assertNothingSent();
});

it('rejects invented fields, ungrounded replies, duplicates, refusals and timeouts without retrying', function (string $reply) {
    Http::fake(function () use ($reply) {
        if ($reply === 'timeout') {
            throw new ConnectionException('Simulated timeout');
        }

        return Http::response(['status' => 'completed', 'output' => [['type' => 'message', 'content' => [[
            'type' => 'output_text', 'text' => $reply,
        ]]]]]);
    });
    expect(app(ApplicationQuestionMapper::class)->suggest(['id' => 'What goods will you sell?']))->toBe([]);
    if ($reply !== 'timeout') {
        Http::assertSentCount(1);
    }
})->with([
    '{"matches":[{"index":6,"key":"products"}]}',
    '{"matches":[{"index":0,"key":"power"}]}',
    '{"matches":[{"index":0,"key":"products"},{"index":0,"key":"products"}]}',
    'unsupported', 'timeout',
]);

it('maps the exact Greenville blank and exports an editable local draft without sending any data', function () {
    $file = getenv('MARKETPLACE_GREENVILLE_BLANK');
    if (! $file) {
        $this->markTestSkipped('Supply the reviewed public PDF and isolated Python worker for the Greenville acceptance check.');
    }
    $bytes = file_get_contents($file);
    $pdf = app(ApplicationPdf::class);
    $map = $pdf->inspect($bytes, true);
    $fields = array_column($map['fields'], null, 'id');
    expect($map['fingerprint'])->toBe('1207e97821f569581e9e77f839485ea4fcbf8bc6b0930b4e6094dd044b99f318')
        ->and($map['reviewed'])->toBeTrue()->and($map['fillable'])->toBeTrue()->and($fields)->toHaveCount(31)
        ->and($fields['company_name']['key'])->toBe('name')->and($fields['products']['key'])->toBe('products')
        ->and($fields['demo_description']['condition'])->toBe('demo_yes')
        ->and($fields['demo_yes']['type'])->toBe('checkbox')->and($fields['demo_no']['type'])->toBe('checkbox')
        ->and(implode(' ', $map['instructions']))->toContain('No application deadline', 'selection notice', '$150', 'if selected', 'Circle');
    foreach (['signature', 'date_year', 'date_day', 'date_month', ...array_map(fn ($i) => 'initial_'.$i, range(1, 6))] as $id) {
        expect($fields[$id]['type'])->toBe('manual')->and($fields[$id]['key'])->toBeNull()
            ->and($fields[$id]['required'])->toBeTrue()->and($fields[$id]['page'])->toBe(1);
    }
    $filled = $pdf->fill($bytes, ['company_name' => 'Sample Studio', 'products' => 'Stoneware',
        'demo_yes' => '1', 'demo_no' => '0', 'demo_description' => 'Throwing a bowl']);
    expect($filled)->toStartWith('%PDF-')->not->toBe($bytes)
        ->and($pdf->inspect($filled, true)['fillable'])->toBeFalse()
        ->and(file_get_contents($file))->toBe($bytes);
    expect(fn () => $pdf->fill($bytes, ['company_name' => str_repeat('X', 200)]))
        ->toThrow(ValidationException::class, 'An answer is too long for its box.');
    expect(fn () => $pdf->fill($bytes, ['demo_yes' => '1', 'demo_no' => '1']))
        ->toThrow(ValidationException::class, 'Choose only one DIY Stage option.');
    Http::assertNothingSent();
});
