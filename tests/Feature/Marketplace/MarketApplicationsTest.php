<?php

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerApplication;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketCall;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\VendorAccount;
use App\Models\User;
use App\Services\Marketplace\BoothFees;
use App\Services\Marketplace\MarketApplications;
use App\Services\Marketplace\MarketNotices;
use App\Services\Marketplace\MarketPlan;
use App\Services\Marketplace\MarketProgramHq;
use App\Services\Marketplace\PilotPolicy;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->withoutVite();
    $staff = User::factory()->create();
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify', 'marketplace.host' => 'marketsandmakers.test',
        'app.url' => 'https://app.theeverbranch.test']);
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
    $this->organizer = Identity::create(['email' => 'fair@example.test', 'active' => true]);
    $this->member = Identity::create(['email' => 'shop@example.test', 'active' => true]);
    $this->market = Market::create(['name' => 'Paper fair', 'slug' => 'paper-fair', 'status' => 'published', 'address' => '12 Test Lane',
        'starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()->addHours(4), 'created_by' => $staff->id, 'timezone' => 'America/New_York']);
    MarketOrganizer::create(['market_id' => $this->market->id, 'identity_id' => $this->organizer->id,
        'requested_name' => $this->market->name, 'status' => 'approved', 'reviewed_by' => $staff->id]);
    $this->shop = Maker::create(['name' => 'Linwood Studio', 'slug' => 'linwood', 'city' => 'Easley', 'story' => 'Fibres', 'status' => 'approved']);
    Membership::create(['maker_id' => $this->shop->id, 'identity_id' => $this->member->id, 'role' => 'owner', 'active' => true]);
    $this->org = ['marketplace_identity' => $this->organizer->id];
    $this->owner = ['marketplace_identity' => $this->member->id];
    $this->host = 'https://marketsandmakers.test';
    $this->manage = $this->host.'/organizer/markets/'.$this->market->id.'/applications';
    $this->apply = $this->host.'/markets/'.$this->market->id.'/apply';
    $this->submit = $this->apply.'/'.$this->shop->id;
    $this->review = $this->manage.'/'.$this->shop->id.'/review';
    $this->settings = ['revision' => 0, 'mode' => 'hosted', 'terms' => 'Handmade only', 'capacity' => 1, 'categories' => 'Paper, Fabric', 'question' => 'How do you print?'];
    $this->form = ['action' => 'submit', 'revision' => 0, 'call_revision' => 1, 'category' => 'Paper', 'statement' => 'Letterpress stationery', 'answer' => 'Wood blocks', 'agree' => '1'];
    $this->form['event_version'] = app(MarketApplications::class)->eventVersion($this->market);
});

test('a same-origin popup uses the shop profile and event questionnaire for a draft and final application', function () {
    $photo = (string) Str::uuid();
    $this->shop->update(['private_details' => ['public_profile' => ['practice' => 'Handbound notebooks', 'photos' => [$photo => 'Linen cover']]]]);
    $settings = [...$this->settings, 'requirements' => ['biography' => 'required'], 'extra_questions' => ['Which press will you bring?']];
    $this->withSession($this->org)->post($this->manage.'/settings', $settings)->assertSessionHasNoErrors();
    $popup = $this->apply.'?maker='.$this->shop->id.'&popup=1';
    $submit = $this->submit.'?popup=1';
    $page = $this->withSession($this->owner)->get($popup)->assertOk()->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertSee('data-application-popup')->assertDontSee('data-application-saved')->assertDontSee('Back to the event')
        ->assertSee('Paper fair')->assertSee($this->market->dateLabel())->assertSee('12 Test Lane')->assertSee('Handmade only')
        ->assertSee('Linwood Studio')->assertSee('Easley')->assertSee('Handbound notebooks')->assertSee($this->host.'/makers/linwood')
        ->assertSee('Linen cover')->assertSee('answers[biography]')->assertSee('How do you print?')->assertSee('Which press will you bring?')
        ->assertSee('name="agree" value="1" required', false)->assertSee($submit)->assertSee('Save draft');
    expect($page->headers->get('Content-Security-Policy'))->toContain("frame-ancestors 'self'");
    expect($page->headers->get('Cache-Control'))->toContain('no-store');

    $form = [...$this->form, 'photos' => [$photo], 'answers' => ['biography' => 'Local bookbinder']];
    $this->post($submit, [...$form, 'action' => 'draft', 'agree' => '0'])->assertRedirect($popup)->assertSessionHasNoErrors();
    $this->get($popup)->assertOk()->assertSee('data-application-saved="draft"', false)->assertSee('Private draft saved')
        ->assertSee('data-application-done')->assertDontSee('Send application');
    expect(MakerApplication::sole()->status)->toBe('draft');
    $this->get($popup)->assertOk()->assertDontSee('data-application-saved')->assertSee('Local bookbinder')->assertSee('Letterpress stationery');
    $this->post($submit, [...$form, 'revision' => 1, 'extra_answers' => ['Hand press']])->assertRedirect($popup)->assertSessionHasNoErrors();
    $this->get($popup)->assertOk()->assertSee('data-application-saved="submitted"', false)->assertSee('Application sent')
        ->assertSee('data-application-done')->assertDontSee('Save private draft');
    $entry = MakerApplication::sole();
    expect($entry->status)->toBe('submitted')->and($entry->submission['photos'])->toBe([$photo])
        ->and($entry->submission['custom'][0]['value'])->toBe('Hand press');
    $this->get($this->apply)->assertOk()->assertSee('Back to the event')->assertSee('Hand press')->assertDontSee('data-application-popup');
});

test('popup validation returns to the same shop and event without weakening consent or ownership', function () {
    $this->withSession($this->org)->post($this->manage.'/settings', $this->settings)->assertSessionHasNoErrors();
    $popup = $this->apply.'?maker='.$this->shop->id.'&popup=1';
    $submit = $this->submit.'?popup=1';
    $this->get($popup)->assertForbidden();
    $this->post($submit, $this->form)->assertForbidden();
    $form = [...$this->form, 'application_scope' => $this->market->id.'-'.$this->shop->id.'-1'];
    $this->withSession($this->owner)->from($this->host)->post($submit, [...$form, 'agree' => '0'])
        ->assertRedirect($popup)->assertSessionHasErrors('agree');
    $this->get($popup)->assertOk()->assertSee('Check your application')->assertSee('Letterpress stationery')->assertSee('Wood blocks')
        ->assertSee('data-application-popup')->assertDontSee('data-application-saved');
    $this->post($submit, [...$form, 'category' => 'Unknown'])->assertRedirect($popup)->assertSessionHasErrors('category');
    $this->get($popup)->assertOk()->assertSee('Choose one of this event’s categories.')->assertDontSee('data-application-done');
    expect(MakerApplication::count())->toBe(0);
});

test('only a date organizer can configure the hosted questionnaire and accepted form versions are checked', function () {
    $questions = ['What will you demonstrate?', 'How do you source paper?', 'What tools do you bring?', 'How much time do you need?', 'How do you limit waste?'];
    $settings = [...$this->settings, 'requirements' => ['biography' => 'required', 'stall' => 'off'], 'extra_questions' => $questions];
    $url = $this->manage.'/settings';
    $this->post($url, $settings)->assertForbidden();
    $this->withSession($this->owner)->post($url, $settings)->assertNotFound();
    $this->withSession($this->org)->postJson($url, [...$settings, 'requirements' => ['unknown' => 'optional']])
        ->assertUnprocessable()->assertJsonValidationErrors('requirements');
    $this->postJson($url, [...$settings, 'extra_questions' => [...$questions, 'One too many?']])
        ->assertUnprocessable()->assertJsonValidationErrors('extra_questions');
    $this->postJson($url, [...$settings, 'extra_questions' => ['  HOW DO YOU PRINT?  ']])
        ->assertUnprocessable()->assertJsonValidationErrors('extra_questions');
    expect(MarketCall::count())->toBe(0);
    $this->post($url, $settings)->assertRedirect()->assertSessionHasNoErrors();
    $this->get($this->manage)->assertOk()->assertSee('requirements[biography]')->assertSee($questions[4]);
    $this->withSession($this->owner)->get($this->apply)->assertOk()->assertSee('answers[biography]')->assertSee('extra_answers[4]')
        ->assertSee($questions[4])->assertDontSee('answers[stall]');
    $this->withSession($this->org)->post($url, [...$settings, 'revision' => 1, 'extra_questions' => ['How do you mix ink?']])
        ->assertRedirect()->assertSessionHasNoErrors();
    $this->withSession($this->owner)->post($this->submit, [...$this->form, 'answers' => ['biography' => 'Printmaker'],
        'extra_answers' => ['Woodcut prints', 'Local mills', 'Roller', 'One hour', 'Paper scraps']])->assertConflict();
    expect(MakerApplication::count())->toBe(0);
});

test('the organizer saves previewed questions for one date and the maker can submit them in the popup', function () {
    $capture = function (string $name, $response) {
        if (getenv('DATE_QUESTION_FIXTURES')) {
            $directory = storage_path('framework/testing/basket-review');
            \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
            file_put_contents($directory.'/date-questions-'.$name.'.html', $response->getContent());
        }
    };
    if (getenv('DATE_QUESTION_FIXTURES')) {
        $this->withVite();
        config(['marketplace.basket_design_preview' => true]);
    }
    $settings = [...$this->settings, 'requirements' => ['biography' => 'optional']];
    $this->withSession($this->org)->post($this->manage.'/settings', $settings)->assertRedirect()->assertSessionHasNoErrors();
    $capture('editor', $this->get($this->manage)->assertOk()->assertSee('Preview questions')->assertSee('Save this date'));
    $other = $this->market->replicate();
    $other->slug = 'second-paper-fair';
    $other->starts_at = $this->market->starts_at->addWeek();
    $other->ends_at = $this->market->ends_at->addWeek();
    $other->save();

    $latest = [...$settings, 'revision' => 1, 'requirements' => ['biography' => 'optional', 'process' => 'required'],
        'extra_questions' => ['How wide is your display?']];
    $this->withSession($this->owner)->post($this->manage.'/settings', $latest)->assertNotFound();
    $this->withSession($this->org)->post($this->manage.'/settings', $latest)->assertRedirect()->assertSessionHasNoErrors();
    $capture('saved', $this->get($this->manage)->assertOk()->assertSee('How wide is your display?'));
    expect(MarketCall::where('market_id', $other->id)->exists())->toBeFalse();

    $popup = $this->apply.'?maker='.$this->shop->id.'&popup=1';
    $submit = $this->submit.'?popup=1';
    $session = $this->withSession($this->owner);
    $capture('maker', $session->get($popup)->assertOk()->assertSee('Materials and techniques (required)')->assertSee('How wide is your display?'));
    $answers = [...$this->form, 'call_revision' => 2, 'answers' => ['process' => 'Hand-pulled prints'], 'extra_answers' => ['Four feet']];
    $this->postJson($submit, [...$answers, 'call_revision' => 1])->assertConflict();
    $this->post($submit, $answers)->assertRedirect($popup)->assertSessionHasNoErrors();
    $capture('submitted', $this->get($popup)->assertOk()->assertSee('Application sent'));
    $this->withSession($this->org)->get($this->manage)->assertOk()->assertSee('Four feet')->assertSee('Hand-pulled prints');
});

test('private questionnaire drafts allow gaps but submit validates required, disabled and unknown responses', function () {
    $settings = [...$this->settings, 'requirements' => ['biography' => 'required', 'price_range' => 'optional', 'contact' => 'optional', 'stall' => 'off'],
        'extra_questions' => ['What will you demonstrate?']];
    $this->withSession($this->org)->post($this->manage.'/settings', $settings)->assertRedirect()->assertSessionHasNoErrors();
    $this->withSession($this->owner)->post($this->submit, [...$this->form, 'action' => 'draft', 'answers' => ['contact' => 'draft-inbox@example.test']])
        ->assertRedirect()->assertSessionHasNoErrors();
    $this->get($this->apply)->assertOk()->assertSee('draft-inbox@example.test')->assertSee('answers[price_range]')->assertSee('extra_answers[0]');
    $this->withSession($this->org)->get($this->manage)->assertOk()->assertDontSee('draft-inbox@example.test');
    $form = [...$this->form, 'revision' => 1, 'answers' => ['biography' => 'A decade at the press'], 'extra_answers' => ['Hand registration']];
    $this->withSession($this->owner)->postJson($this->submit, [...$form, 'answers' => ['biography' => '  ']])
        ->assertUnprocessable()->assertJsonValidationErrors('answers.biography');
    $this->postJson($this->submit, [...$form, 'extra_answers' => []])->assertUnprocessable()->assertJsonValidationErrors('extra_answers.0');
    foreach (['stall', 'invented_key'] as $field) {
        $this->postJson($this->submit, [...$form, 'answers' => [...$form['answers'], $field => 'Unexpected answer']])
            ->assertUnprocessable()->assertJsonValidationErrors('answers');
    }
    $this->postJson($this->submit, [...$form, 'extra_answers' => ['Hand registration', 'Unexpected answer']])
        ->assertUnprocessable()->assertJsonValidationErrors('extra_answers');
    $this->postJson($this->submit, [...$form, 'answers' => ['biography' => ['label' => 'Spoof', 'value' => 'Wrong type']]])->assertUnprocessable();
    $draft = MakerApplication::sole();
    expect($draft->revision)->toBe(1)->and($draft->status)->toBe('draft')->and($draft->submitted_at)->toBeNull()
        ->and($draft->submission['responses']['contact']['value'])->toBe('draft-inbox@example.test');
    $this->post($this->submit, $form)->assertRedirect()->assertSessionHasNoErrors();
    expect(MakerApplication::sole()->status)->toBe('submitted');
});

test('the encrypted questionnaire snapshot keeps original prompts and answers private after the call changes', function () {
    $question = 'What will you demonstrate?';
    $settings = [...$this->settings, 'requirements' => ['biography' => 'required', 'price_range' => 'optional', 'contact' => 'optional', 'stall' => 'off'],
        'extra_questions' => [$question]];
    $this->withSession($this->org)->post($this->manage.'/settings', $settings)->assertRedirect()->assertSessionHasNoErrors();
    $answers = ['biography' => 'I learned at the riverfront press.', 'price_range' => '$12 to $140', 'contact' => 'ink-room@example.test'];
    $demo = 'Hand printing & registration';
    $this->withSession($this->owner)->post($this->submit, [...$this->form, 'answers' => $answers, 'extra_answers' => [$demo]])
        ->assertRedirect()->assertSessionHasNoErrors();
    $entry = MakerApplication::sole();
    $snapshot = $entry->submission;
    expect($snapshot['responses']['biography']['label'])->toBeString()->not->toBeEmpty()
        ->and($snapshot['responses']['biography']['required'])->toBeTrue()
        ->and($snapshot['responses']['biography']['value'])->toBe($answers['biography'])
        ->and($snapshot['responses']['contact']['required'])->toBeFalse()
        ->and($snapshot['responses']['price_range']['value'])->toBe($answers['price_range'])
        ->and($snapshot['responses'])->not->toHaveKey('stall')
        ->and($snapshot['custom'][0])->toMatchArray(['label' => $question, 'value' => $demo])
        ->and($entry->toArray())->not->toHaveKey('submission');
    foreach ([$entry->getRawOriginal('submission'), DB::table('marketplace_customer_notifications')->pluck('message')->implode(' '),
        DB::table('marketplace_audits')->pluck('details')->implode(' ')] as $stored) {
        expect($stored)->not->toContain($answers['contact'])->not->toContain($answers['biography'])->not->toContain($demo);
    }
    $this->withSession($this->org)->post($this->manage.'/settings', [...$this->settings, 'revision' => 1,
        'requirements' => ['biography' => 'off', 'contact' => 'off'], 'extra_questions' => ['What is your setup time?']])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($entry->fresh()->submission)->toBe($snapshot);
    $this->get($this->manage)->assertOk()->assertSee($question)->assertSee($demo)->assertSee($answers['contact'])->assertSee($answers['price_range']);
    $this->withSession($this->owner)->get($this->apply)->assertOk()->assertSee($question)->assertSee($demo)->assertSee($answers['biography']);
    $outsider = Identity::create(['email' => 'other-visitor@example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $outsider->id])->get($this->apply)->assertOk()->assertDontSee($demo)->assertDontSee($answers['contact']);
    $this->get($this->apply.'?maker='.$this->shop->id)->assertForbidden();
    $this->get($this->manage)->assertNotFound();
    $this->get($this->host.'/markets/'.$this->market->slug)->assertOk()->assertDontSee($demo)->assertDontSee($answers['contact']);
});

test('a new date offers only reusable answers requested from the same shop and submitting owner', function () {
    $settings = [...$this->settings, 'requirements' => ['biography' => 'required', 'price_range' => 'optional', 'contact' => 'optional'],
        'extra_questions' => ['What will you demonstrate?']];
    $this->withSession($this->org)->post($this->manage.'/settings', $settings)->assertRedirect()->assertSessionHasNoErrors();
    $this->withSession($this->owner)->post($this->submit, [...$this->form,
        'answers' => ['biography' => 'Apprenticed in Easley', 'price_range' => 'Collector prices', 'contact' => 'day-contact@example.test'],
        'extra_answers' => ['Market-specific demonstration']])->assertRedirect()->assertSessionHasNoErrors();
    $source = MakerApplication::sole();
    $this->get($this->apply)->assertViewHas('reuse', []);
    $newDate = function () {
        $date = $this->market->replicate();
        $date->slug = 'paper-fair-'.Str::uuid();
        $date->save();

        return $date;
    };
    $second = $newDate();
    $approval = MarketOrganizer::sole()->replicate();
    $approval->market_id = $second->id;
    $approval->save();
    $this->withSession($this->org)->post($this->host.'/organizer/markets/'.$second->id.'/applications/settings',
        [...$this->settings, 'requirements' => ['biography' => 'required', 'contact' => 'optional', 'price_range' => 'off']])
        ->assertRedirect()->assertSessionHasNoErrors();
    $coowner = Identity::create(['email' => 'coowner@example.test', 'active' => true]);
    Membership::create(['maker_id' => $this->shop->id, 'identity_id' => $coowner->id, 'role' => 'owner', 'active' => true]);
    $other = Maker::create(['name' => 'Second studio', 'slug' => 'second-studio', 'city' => 'Easley', 'story' => 'Wood', 'status' => 'approved']);
    Membership::create(['maker_id' => $other->id, 'identity_id' => $this->member->id, 'role' => 'owner', 'active' => true]);
    $target = $this->host.'/markets/'.$second->id.'/apply?maker=';
    $this->withSession(['marketplace_identity' => $coowner->id])->get($target.$this->shop->id)->assertOk()
        ->assertViewHas('reuse', [])->assertDontSee('Apprenticed in Easley');
    $this->withSession($this->owner)->get($target.$other->id)->assertOk()->assertViewHas('reuse', [])->assertDontSee('Apprenticed in Easley');

    // An active co-owner may submit a full page of newer applications.
    for ($n = 0; $n < 15; $n++) {
        $date = $newDate();
        $snapshot = $source->submission;
        $snapshot['identity_id'] = $coowner->id;
        $snapshot['responses']['biography']['value'] = 'Co-owner biography';
        $source->replicate()->fill(['id' => MakerApplication::keyFor($date->id, $this->shop->id), 'market_id' => $date->id,
            'submitted_at' => now()->addMinute(), 'submission' => $snapshot])->save();
    }
    // Recent withdrawn or unsubmitted work must never replace the last eligible submission.
    foreach (['withdrawn', 'draft'] as $state) {
        $date = $newDate();
        $copy = $source->replicate();
        $snapshot = $source->submission;
        $snapshot['responses']['biography']['value'] = 'Discarded biography';
        $copy->fill(['id' => MakerApplication::keyFor($date->id, $this->shop->id), 'market_id' => $date->id, 'status' => $state,
            'submitted_at' => $state === 'draft' ? null : now()->addMinute(), 'submission' => $snapshot])->save();
    }
    $this->get($target.$this->shop->id)->assertOk()->assertViewHas('reuse', ['biography' => 'Apprenticed in Easley'])
        ->assertSee('>Apprenticed in Easley</textarea>', false)->assertSee('<option selected>Paper</option>', false)
        ->assertDontSee('data-reuse-tools')->assertDontSee('Wood blocks')
        ->assertDontSee('Co-owner biography')->assertDontSee('Discarded biography')->assertDontSee('day-contact@example.test')
        ->assertDontSee('Collector prices')->assertDontSee('Market-specific demonstration');
    expect(MakerApplication::where('market_id', $second->id)->exists())->toBeFalse();
});

test('private shop settings fill each new show independently and never copy event answers or consent', function () {
    $url = $this->host.'/maker/'.$this->shop->id.'/markets/application-details';
    $this->shop->update(['private_details' => ['bring_category' => 'paper', 'phone' => 'private-phone', 'public_profile' => ['practice' => 'Fine books']]]);
    $settings = [...$this->settings, 'requirements' => ['process' => 'required', 'power' => 'optional'], 'extra_questions' => ['Which booth?']];
    $this->withSession($this->org)->post($this->manage.'/settings', $settings)->assertSessionHasNoErrors();
    $this->get($url)->assertForbidden();
    $this->post($url)->assertForbidden();
    $page = $this->withSession($this->owner)->get($url)->assertOk()->assertSee('Fine books')->assertSee('value="paper"', false)
        ->assertDontSee('private-phone')->assertDontSee('answers[power]');
    expect($page->headers->get('Cache-Control'))->toContain('private', 'no-store');
    $this->get($this->apply)->assertSee('<option selected>Paper</option>', false);
    $input = ['revision' => $page->viewData('defaults')['revision'], 'portfolio' => 'https://portfolio.test/books',
        'statement' => 'Hand stitched', 'category' => 'Fabric', 'answers' => ['process' => 'Linen & thread', 'price_range' => 'Private estimate']];
    $this->post($url, [...$input, 'answers' => ['power' => '120V']])->assertSessionHasErrors('answers');
    $this->post($url, [...$input, 'portfolio' => 'https://user@example.test/'])->assertSessionHasErrors('portfolio');
    $this->post($url, $input)->assertRedirect($this->host.'/maker/'.$this->shop->id.'?tab=markets')->assertSessionHasNoErrors();
    $this->post($url, $input)->assertSessionHasErrors('revision');
    expect($this->shop->refresh()->getRawOriginal('private_details'))->not->toContain('Hand stitched')
        ->and($this->shop->private_details['phone'])->toBe('private-phone')->and(MakerApplication::count())->toBe(0);
    $popup = $this->apply.'?maker='.$this->shop->id.'&popup=1';
    foreach ([$this->apply, $popup] as $path) {
        $this->get($path)->assertOk()->assertSee('<option selected>Fabric</option>', false)->assertSee('>Hand stitched</textarea>', false)
            ->assertSee('https://portfolio.test/books')->assertSee('>Linen &amp; thread</textarea>', false)
            ->assertSee('name="agree" value="1" required>', false)->assertSee('name="answers[power]"', false)
            ->assertSee('Which booth?')->assertDontSee('private-phone')->assertDontSee('Private estimate');
    }
    $this->post($this->submit.'?popup=1', [...$this->form, 'application_scope' => $this->market->id.'-'.$this->shop->id.'-1',
        'agree' => 0, 'answers' => ['process' => ''], 'statement' => 'Only here'])->assertSessionHasErrors('agree');
    $this->get($popup)->assertSee('Only here')->assertDontSee('Linen &amp; thread', false);
    $this->post($this->submit, [...$this->form, 'action' => 'draft', 'statement' => '', 'answers' => ['process' => 'For one booth']])
        ->assertSessionHasNoErrors();
    $this->get($popup)->assertSee('For one booth')->assertDontSee('Hand stitched')->assertDontSee('Fine books')
        ->assertDontSee('https://portfolio.test/books');
    $this->get($url)->assertSee('Hand stitched')->assertDontSee('For one booth');
    $other = Identity::create(['email' => 'other-owner@example.test', 'active' => true]);
    Membership::create(['maker_id' => $this->shop->id, 'identity_id' => $other->id, 'role' => 'owner', 'active' => true]);
    $this->withSession(['marketplace_identity' => $other->id])->get($url)->assertOk()->assertDontSee('Hand stitched');
    $this->post($url, $input)->assertSessionHasErrors('revision');
    expect(MakerApplication::sole()->status)->toBe('draft');
});

test('incompatible show categories stay unselected and an owner can clear automatic suggestions', function () {
    $this->shop->update(['private_details' => ['bring_category' => 'Prints']]);
    $this->withSession($this->org)->post($this->manage.'/settings', $this->settings)->assertSessionHasNoErrors();
    $this->withSession($this->owner)->get($this->apply)->assertDontSee('<option selected', false);
    $url = $this->host.'/maker/'.$this->shop->id.'/markets/application-details';
    $revision = $this->get($url)->viewData('defaults')['revision'];
    $this->post($url, ['revision' => $revision, 'category' => '', 'portfolio' => ''])->assertSessionHasNoErrors();
    $this->get($this->apply)->assertDontSee('value="'.$this->host.'/makers/linwood"', false)->assertSee('Fibres');
});

test('a required five photo jury set accepts distinct current gallery slots from this shop only', function () {
    $slots = ['work_1', 'work_2', 'work_3', 'booth', 'process'];
    $photos = [];
    foreach ($slots as $slot) {
        $photos[$slot] = (string) Str::uuid();
    }
    $foreign = (string) Str::uuid();
    $this->shop->update(['private_details' => ['public_profile' => ['photos' => array_flip($photos)]]]);
    Maker::create(['name' => 'Another shop', 'slug' => 'other', 'city' => 'Easley', 'story' => 'Ink', 'status' => 'approved',
        'private_details' => ['public_profile' => ['photos' => [$foreign => 'Not my process']]]]);
    $this->withSession($this->org)->post($this->manage.'/settings', [...$this->settings, 'requirements' => ['portfolio_set' => 'required']])
        ->assertRedirect()->assertSessionHasNoErrors();
    $form = $this->withSession($this->owner)->get($this->apply)->assertOk()->assertDontSee($foreign);
    foreach ($slots as $slot) {
        $form->assertSee('jury_photos['.$slot.']');
    }
    $this->postJson($this->submit, [...$this->form, 'photos' => array_values($photos)])
        ->assertUnprocessable()->assertJsonValidationErrors('jury_photos');
    $this->postJson($this->submit, [...$this->form, 'jury_photos' => array_slice($photos, 0, 4)])
        ->assertUnprocessable()->assertJsonValidationErrors('jury_photos');
    foreach ([$foreign, $photos['work_1']] as $invalid) {
        $this->postJson($this->submit, [...$this->form, 'jury_photos' => [...$photos, 'process' => $invalid]])
            ->assertUnprocessable()->assertJsonValidationErrors('jury_photos');
    }
    expect(MakerApplication::count())->toBe(0);
    $this->post($this->submit, [...$this->form, 'jury_photos' => $photos])->assertRedirect()->assertSessionHasNoErrors();
    $entry = MakerApplication::sole();
    expect($entry->submission['jury_photos'])->toMatchArray($photos)
        ->and($entry->submission['photos'])->toEqualCanonicalizing(array_values($photos))
        ->and($entry->getRawOriginal('submission'))->not->toContain($photos['process']);
    $jury = $this->withSession($this->org)->get($this->manage)->assertOk()->assertDontSee($foreign);
    foreach ($photos as $uuid) {
        $jury->assertSee($uuid);
    }
    $this->shop->update(['private_details' => ['public_profile' => ['photos' => array_flip(array_slice($photos, 0, 4))]]]);
    $this->get($this->manage)->assertOk()->assertDontSee($photos['process'])->assertSee($photos['booth']);
});

test('a date is listing only by default, can direct makers elsewhere and cannot be bypassed through the old endpoint', function () {
    $this->get($this->manage)->assertForbidden();
    $this->withSession($this->owner)->get($this->manage)->assertNotFound();
    $this->get($this->apply)->assertOk()->assertSee('isn’t taking new applications');
    $this->post($this->submit, $this->form)->assertConflict();
    $this->post($this->host.'/maker/'.$this->shop->id.'/markets', ['market_id' => $this->market->id, 'action' => 'apply'])->assertRedirect();
    expect(DB::table('marketplace_market_makers')->count())->toBe(0);
    $this->withSession($this->org)->get($this->manage)->assertOk()->assertSee('Listing only');
    $this->post($this->manage.'/settings', ['mode' => 'external', 'revision' => 0, 'url' => 'https://person:password@external.test/apply'])->assertSessionHasErrors('url');
    $this->post($this->manage.'/settings', ['mode' => 'external', 'revision' => 0, 'url' => 'https://external.test/apply'])->assertSessionHasNoErrors();
    $this->get($this->apply)->assertOk()->assertSee('https://external.test/apply');
    $this->post($this->manage.'/settings', $this->settings)->assertConflict();
    $this->post($this->manage.'/settings', ['mode' => 'invite', 'revision' => 1])->assertSessionHasNoErrors();
    $this->withSession($this->owner)->post($this->submit, $this->form)->assertConflict();
    expect(MakerApplication::count())->toBe(0);
});

test('only external applications validate and save the application link', function (string $mode) {
    $this->withSession($this->org)->post($this->manage.'/settings', [
        'mode' => 'external', 'revision' => 0, 'url' => 'https://external.test/apply',
    ])->assertSessionHasNoErrors();
    $this->post($this->manage.'/settings', [
        'mode' => $mode, 'revision' => 1, 'url' => 'example.org',
    ])->assertSessionHasNoErrors();

    $call = MarketCall::findOrFail($this->market->id);
    expect($call->mode)->toBe($mode)
        ->and($call->details)->not->toHaveKey('url');
    $this->post($this->manage.'/settings', ['mode' => 'external', 'revision' => 2])->assertSessionHasErrors('url');
})->with(['hosted', 'invite', 'listing']);

test('an encrypted draft, review, offer and separate maker confirmation produce one roster entry and one booth', function () {
    $this->withSession($this->org)->post($this->manage.'/settings', $this->settings)->assertSessionHasNoErrors();
    $this->get($this->apply)->assertOk()->assertSee('Handmade only');
    $this->post($this->submit, $this->form)->assertForbidden();
    $this->withSession($this->owner)->get($this->apply)->assertOk()->assertSee('Send application');
    $this->post($this->submit, ['action' => 'draft', 'revision' => 0, 'call_revision' => 1, 'statement' => 'Early work', 'event_version' => $this->form['event_version']])->assertSessionHasNoErrors();
    $this->withSession($this->org)->get($this->manage)->assertOk()->assertDontSee('Early work');
    $this->withSession($this->owner)->post($this->submit, $this->form)->assertConflict();
    $this->post($this->submit, [...$this->form, 'revision' => 1, 'category' => 'Food'])->assertSessionHasErrors('category');
    $this->post($this->submit, [...$this->form, 'revision' => 1])->assertSessionHasNoErrors();
    expect(DB::table('marketplace_maker_applications')->value('submission'))->not->toContain('Letterpress');
    $this->withSession($this->org)->get($this->manage)->assertOk()->assertSee('Letterpress stationery');
    $this->post($this->review, ['action' => 'score', 'revision' => 2, 'score' => 4, 'note' => 'Private juror note'])->assertSessionHasNoErrors();
    $this->post($this->review, ['action' => 'waitlist', 'revision' => 3])->assertSessionHasNoErrors();
    $this->post($this->review, ['action' => 'offer', 'revision' => 4, 'feedback' => 'Welcome to the fair'])->assertSessionHasNoErrors();
    $this->post($this->review, ['action' => 'decline', 'revision' => 4])->assertConflict();
    expect(DB::table('marketplace_market_makers')->count())->toBe(0);
    $this->post($this->manage.'/settings', ['mode' => 'listing', 'revision' => 1])->assertSessionHasNoErrors();
    $this->withSession($this->owner)->get($this->apply)->assertOk()->assertSee('Welcome to the fair')->assertDontSee('Private juror note');
    $this->post($this->submit, ['action' => 'confirm', 'revision' => 5])->assertSessionHasNoErrors();
    $this->post($this->submit, ['action' => 'confirm', 'revision' => 5])->assertConflict();
    expect(DB::table('marketplace_market_makers')->sole()->status)->toBe('approved');
    $booth = ['maker_id' => $this->shop->id, 'revision' => 2, 'booth' => 'A4'];
    $this->post($this->manage.'/booths', $booth)->assertNotFound();
    $this->withSession($this->org)->post($this->manage.'/booths', $booth)->assertSessionHasNoErrors();
    $this->postJson($this->manage.'/booths', $booth)->assertConflict();
    $this->get($this->manage)->assertOk()->assertSee('A4 · current')->assertSee('0 fully paid, confirmed booths')->assertSee('$0.00');
    $this->withSession($this->owner)->get($this->apply)->assertOk()->assertSeeText('Booth A4');
    $this->post($this->host.'/maker/'.$this->shop->id.'/markets', ['market_id' => $this->market->id, 'action' => 'withdraw'])->assertRedirect();
    expect(MakerApplication::sole()->status)->toBe('withdrawn');
});

test('a decision returns to the same application and keeps public feedback separate from scoring', function () {
    if (getenv('REVIEW_CAPTURE')) {
        $this->withVite();
        config(['marketplace.basket_design_preview' => true]);
    }
    $capture = function ($response, string $stage) {
        if ($label = getenv('REVIEW_CAPTURE')) {
            $dir = storage_path('framework/testing/basket-review');
            \Illuminate\Support\Facades\File::ensureDirectoryExists($dir);
            file_put_contents($dir.'/organizer-'.$label.'-'.$stage.'.html', $response->getContent());
        }
    };
    $this->withSession($this->org)->post($this->manage.'/settings', [...$this->settings, 'capacity' => 3])->assertSessionHasNoErrors();
    $this->withSession($this->owner)->post($this->submit, $this->form)->assertSessionHasNoErrors();
    $this->withSession($this->org);
    $initial = $this->get($this->manage)->assertOk();
    $capture($initial, 'review');
    $initial->assertSeeInOrder(['Offer a space', 'Application answers', 'Letterpress stationery']);
    $target = $this->manage.'?application='.$this->shop->id.'#application-'.$this->shop->id;
    $this->post($this->review, ['action' => 'revision', 'revision' => 1, 'feedback' => ''])
        ->assertRedirect($target)->assertSessionHasErrors('feedback');
    $this->get($target)->assertOk()->assertSee('id="application-'.$this->shop->id.'" open', false)->assertSee('The feedback field is required');
    $this->post($this->review, ['action' => 'score', 'revision' => 1, 'score' => 4, 'note' => 'Internal note'])
        ->assertRedirect($target)->assertSessionHasNoErrors();
    $this->get($target)->assertOk()->assertSee('id="application-'.$this->shop->id.'" open', false)->assertSee('Internal note');
    $this->post($this->review, ['action' => 'offer', 'revision' => 2, 'feedback' => 'Welcome to the fair'])->assertRedirect($target);
    $capture($this->get($target)->assertOk()->assertSeeText('Awaiting confirmation')->assertSee('Welcome to the fair'), 'offered');
    $this->withSession($this->owner);
    $offer = $this->get($this->apply)->assertOk()->assertSeeInOrder(['Confirm my attendance', 'What you submitted'])
        ->assertSee('Welcome to the fair')->assertDontSee('Internal note');
    $capture($offer, 'maker');
    $this->post($this->submit, ['action' => 'confirm', 'revision' => 3])->assertSessionHasNoErrors();
    $confirmed = $this->withSession($this->org)->get($target)->assertOk()->assertSeeInOrder(['Assign booth', 'Application answers', 'Letterpress stationery']);
    $capture($confirmed, 'confirmed');
    $boothTarget = $this->manage.'?booth_maker='.$this->shop->id.'#booth-maker-'.$this->shop->id;
    $confirmed->assertSee($boothTarget);
    $capture($this->get($boothTarget)->assertOk()->assertSeeText('Back to application')->assertSee($target), 'assign');
    $booth = ['maker_id' => (string) $this->shop->id, 'revision' => '1', 'booth' => 'A4'];
    $this->post($this->manage.'/booths', $booth)->assertRedirect($boothTarget)->assertSessionHasNoErrors();
    $capture($this->get($boothTarget)->assertOk()->assertSeeText('Booth A4 saved.')->assertSeeText('A4 · current'), 'saved');
    $this->post($this->manage.'/booths', $booth)->assertRedirect($boothTarget)
        ->assertSessionHasErrors(['booth' => 'The roster changed. Review the current booth before saving.'], null, 'boothAssignment');
    $capture($this->get($boothTarget)->assertOk()->assertSeeText('The roster changed. Review the current booth before saving.')
        ->assertSeeText('A4 · current')->assertDontSeeText('Booth A4 saved.'), 'conflict');
    $other = Maker::create(['name' => 'Willow Studio', 'slug' => 'willow', 'status' => 'approved', 'city' => 'Easley', 'story' => 'Basketry']);
    $this->market->makers()->attach($other, ['status' => 'approved', 'booth' => 'A3']);
    $this->post($this->manage.'/booths', [...$booth, 'previous' => 'A4', 'booth' => 'A3'])->assertRedirect($boothTarget)
        ->assertSessionHasErrors(['booth' => 'That booth is already reserved. Choose another space.'], null, 'boothAssignment');
    $this->get($boothTarget)->assertOk()->assertSeeText('That booth is already reserved. Choose another space.')->assertSeeText('A4 · current');
    $this->post($this->manage.'/booths', [...$booth, 'revision' => 0, 'previous' => 'A4', 'booth' => 'A5'])->assertRedirect($boothTarget)
        ->assertSessionHasErrors(['booth' => 'The booth map changed. Choose from the current map.'], null, 'boothAssignment');
    $this->get($boothTarget)->assertOk()->assertSeeText('A4 · current');
    $this->post($this->manage.'/booths', [...$booth, 'previous' => 'A4', 'booth' => 'A5'])->assertRedirect($boothTarget);
    $capture($this->get($boothTarget)->assertOk()->assertSeeText('Booth A5 saved.'), 'reassigned');
    $capture($this->get($target)->assertOk()->assertSeeText('Booth A5')->assertSeeText('Edit booth'), 'updated-review');
    $capture($this->withSession($this->owner)->get($this->apply)->assertOk()->assertSeeText('Booth A5')->assertDontSee('Internal note'), 'maker-booth');
    $this->get($this->host.'/account/notifications')->assertOk()
        ->assertSeeText('Space offered')->assertDontSeeText('awaiting your confirmation')->assertSeeText('Booth updated');
    $this->get($boothTarget)->assertNotFound();
    $this->flushSession();
    $this->get($this->host.'/markets/'.$this->market->slug)->assertOk()->assertSeeText('Linwood Studio')
        ->assertSeeText('A5')->assertDontSeeText('Letterpress stationery');
    $this->withSession($this->org)->post($this->manage.'/booths', [...$booth, 'previous' => 'A5', 'booth' => ''])->assertRedirect($boothTarget);
    $this->get($boothTarget)->assertOk()->assertSeeText('Booth cleared.')->assertDontSeeText('A5 · current');
});

test('organizer queues separate decisions from follow-up and keep the next application in reach', function () {
    $captures = getenv('QUEUE_CAPTURE');
    if ($captures) {
        $this->withVite();
        config(['marketplace.basket_design_preview' => true]);
    }
    $capture = function (string $key, $response) use ($captures): void {
        if ($captures) {
            $directory = storage_path('framework/testing/basket-review');
            \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
            file_put_contents($directory.'/organizer-queue-'.$key.'.html', $response->getContent());
        }
    };
    $this->withSession($this->org)->post($this->manage.'/settings', ['capacity' => 10] + $this->settings)->assertSessionHasNoErrors();
    $this->withSession($this->owner)->post($this->submit, $this->form)->assertSessionHasNoErrors();
    $entry = MakerApplication::sole();
    $shops = [];
    foreach (['Pine & Ink' => 'submitted', 'Clay House' => 'offered', 'Sage Textiles' => 'confirmed',
        'My Paper Goods' => 'submitted', 'Private Draft Shop' => 'draft'] as $name => $state) {
        $shop = Maker::create(['name' => $name, 'slug' => Str::slug($name), 'city' => 'Easley', 'story' => 'Handmade goods', 'status' => 'approved']);
        $shops[$name] = $shop->id;
        $record = $entry->replicate();
        $record->fill([
            'id' => MakerApplication::keyFor($this->market->id, $shop->id), 'maker_id' => $shop->id, 'status' => $state,
            'submitted_at' => $state === 'draft' ? null : $entry->submitted_at?->copy()->addSecond(),
            'submission' => ['statement' => 'Work from '.$name, 'identity_id' => $name === 'My Paper Goods' ? $this->organizer->id : $this->member->id] + $entry->submission,
        ])->save();
    }
    $this->withSession($this->org);
    $dashboard = $this->get(route('marketplace.public.organizer.dashboard', ['date' => $this->market->id]))->assertOk();
    $queue = $this->manage.'?queue=review';
    $selected = $this->manage.'?application='.$this->shop->id.'&queue=review#application-'.$this->shop->id;
    $dashboard->assertSee($queue.'#review', false);
    $capture('dashboard', $dashboard);
    $new = $this->get($queue)->assertOk()->assertSeeTextInOrder(['To review', 'Follow-up', 'All', 'Linwood Studio', 'Pine & Ink'])
        ->assertDontSeeText('Clay House')->assertDontSeeText('Sage Textiles')->assertDontSeeText('My Paper Goods')->assertDontSeeText('Private Draft Shop');
    $capture('review', $new);
    $this->get($this->manage.'?queue=follow-up')->assertOk()->assertSeeText('Clay House')->assertDontSeeText('Pine & Ink');
    $this->get($this->manage)->assertOk()->assertSeeText('Clay House')->assertSeeText('Sage Textiles')->assertSeeText('My Paper Goods')
        ->assertDontSeeText('Private Draft Shop');
    $this->post($this->review, ['action' => 'revision', 'revision' => 1, 'queue' => 'review'])->assertRedirect($selected)->assertSessionHasErrors('feedback');
    $this->get($selected)->assertOk()->assertSee('id="application-'.$this->shop->id.'" open', false)->assertSee('The feedback field is required');
    $this->post($this->review, ['action' => 'offer', 'revision' => 1, 'queue' => 'review', 'feedback' => 'Welcome'])
        ->assertRedirect($selected)->assertSessionHasNoErrors();
    $nextMaker = $shops['Pine & Ink'];
    $next = $this->get($selected)->assertOk()->assertSeeText('Next application')->assertSeeText('Awaiting confirmation')
        ->assertSee('application='.$nextMaker.'&amp;queue=review#application-'.$nextMaker, false);
    $capture('after-offer', $next);
    $focusNext = $this->manage.'?application='.$nextMaker.'&queue=review#application-'.$nextMaker;
    $capture('next', $this->get($focusNext)->assertOk()->assertSee('id="application-'.$nextMaker.'" open', false));
    $this->get($queue)->assertOk()->assertSeeText('Pine & Ink')->assertDontSeeText('Linwood Studio');
    $capture('all', $this->get($this->manage)->assertOk());
    $capture('follow-up', $this->get($this->manage.'?queue=follow-up')->assertOk()->assertSeeText('Linwood Studio'));
    $this->post($this->manage.'/'.$nextMaker.'/review', ['action' => 'decline', 'revision' => 1, 'queue' => 'review'])
        ->assertRedirect();
    $this->get($queue)->assertOk()->assertSeeText('No applications need your review.');
    $this->withSession($this->owner);
    $this->get($queue)->assertNotFound();
    $capture('maker-offer', $this->get($this->apply)->assertOk()->assertSeeInOrder(['Confirm my attendance', 'What you submitted']));
    $this->post($this->submit, ['action' => 'confirm', 'revision' => 2])->assertSessionHasNoErrors();
    $capture('maker-unassigned', $this->get($this->apply)->assertOk()->assertSeeText('Booth pending'));
    $boothView = $this->manage.'?booth_maker='.$this->shop->id.'#booth-maker-'.$this->shop->id;
    $this->withSession($this->org);
    $applicationView = $this->manage.'?application='.$this->shop->id.'#application-'.$this->shop->id;
    $capture('confirmed-review', $this->get($applicationView)->assertOk()->assertSee($boothView));
    $capture('assign', $this->get($boothView)->assertOk()->assertSeeText('Back to application'));
    $this->post($this->manage.'/booths', [
        'maker_id' => $this->shop->id, 'revision' => 1, 'booth' => 'A4',
    ])->assertSessionHasNoErrors();
    $capture('assigned', $this->get($boothView)->assertOk()->assertSee('A4 · current'));
    $capture('maker-confirmed', $this->withSession($this->owner)->get($this->apply)->assertOk()->assertSeeText('Booth A4'));
});

test('confirmed makers get one booth alert for the current assignment even on a market without pickup', function () {
    $alerts = $this->host.'/account/notifications';
    $boothPage = $this->apply.'?maker='.$this->shop->id.'#your-booth';
    $this->market->makers()->attach($this->shop->id, ['status' => 'approved']);
    $this->withSession($this->org)->post($this->manage.'/settings', $this->settings)->assertSessionHasNoErrors();
    $first = ['maker_id' => $this->shop->id, 'revision' => 1, 'booth' => 'A2'];
    $this->post($this->manage.'/booths', $first)->assertRedirect($this->manage.'?booth_maker='.$this->shop->id.'#booth-maker-'.$this->shop->id)->assertSessionHasNoErrors();
    $this->get($alerts)->assertOk()->assertDontSeeText('Booth updated');
    $notices = fn () => DB::table('marketplace_customer_notifications')->where('kind', 'maker_booth');
    $notice = $notices()->sole();
    expect($notice->identity_id)->toBe($this->member->id);
    $this->withSession($this->owner)->get($alerts)->assertOk()->assertSee('Paper fair · Linwood Studio · Booth updated')->assertSee($boothPage);
    $this->get($this->apply)->assertOk()->assertSee('id="your-booth"', false)->assertSeeText('Booth A2');
    $this->post($alerts.'/'.$notice->event_key.'/read')->assertRedirect();
    expect($notices()->sole()->read_at)->not->toBeNull();

    $this->withSession($this->org)->post($this->manage.'/booths', $first + ['previous' => 'A2'])->assertSessionHasNoErrors();
    expect($notices()->sole()->read_at)->not->toBeNull();
    $this->post($this->manage.'/booths', array_replace($first, ['previous' => 'A2', 'booth' => 'A4']))->assertSessionHasNoErrors();
    $this->postJson($this->manage.'/booths', $first)->assertConflict();
    expect($notices()->sole()->event_key)->toBe($notice->event_key)
        ->and($notices()->sole()->read_at)->toBeNull();
    $this->withSession($this->owner)->get($boothPage)->assertOk()->assertSeeText('Booth A4')->assertDontSeeText('Booth A2');

    $this->withSession($this->org)->post($this->manage.'/booths', array_replace($first, ['previous' => 'A4', 'booth' => '']))->assertSessionHasNoErrors();
    $this->withSession($this->owner)->get($this->apply)->assertOk()->assertSeeText('Booth pending')->assertDontSeeText('Booth A4');
    $changes = Audit::where('action', 'market.maker_booth_changed')->where('subject_id', $this->market->id)->orderBy('id')->get();
    expect($changes->pluck('details.current')->all())->toBe(['Booth A2', 'Booth A4', 'Booth pending'])
        ->and($changes->pluck('details.previous')->all())->toBe(['Booth pending', 'Booth A2', 'Booth A4']);
    $this->assertNull($this->market->pickup_location_id);
    DB::transaction(fn () => app(MarketNotices::class)->save('market:'.$this->market->id, $this->market->id,
        ['notice_text' => 'Weather closure', 'notice_type' => 'cancelled'], false));
    $this->get($alerts)->assertOk()->assertSeeText('Paper fair · Market canceled')->assertSeeText('View date')
        ->assertDontSeeText('View booth')->assertDontSee($boothPage);
    DB::transaction(fn () => app(MarketNotices::class)->save('market:'.$this->market->id, $this->market->id, [], true));
    $this->get($alerts)->assertOk()->assertSeeText('View booth')->assertSee($boothPage);
    $this->member->memberships()->where('maker_id', $this->shop->id)->update(['active' => false]);
    $this->get($alerts)->assertOk()->assertDontSeeText('Booth updated');
    $this->get($boothPage)->assertForbidden();
    $this->member->memberships()->where('maker_id', $this->shop->id)->update(['active' => true]);
    $this->market->makers()->updateExistingPivot($this->shop->id, ['status' => 'withdrawn']);
    $this->get($alerts)->assertOk()->assertDontSeeText('Booth updated');
    $this->get($this->apply)->assertOk()->assertDontSee('id="your-booth"', false);
});

test('an organizer opens the right application from an alert and returns to the booth they publish', function () {
    config(['marketplace.basket_design_preview' => true]);
    $inbox = $this->host.'/account/notifications';
    $target = $this->manage.'?application='.$this->shop->id.'#application-'.$this->shop->id;
    $boothPage = $this->manage.'?booth_maker='.$this->shop->id.'#booth-maker-'.$this->shop->id;
    $public = $this->host.'/markets/'.$this->market->slug;

    $this->withSession($this->org)->post($this->manage.'/settings', $this->settings)->assertSessionHasNoErrors();
    $this->withSession($this->owner)->post($this->submit, $this->form)->assertSessionHasNoErrors();
    $this->withSession($this->org)->get($inbox)->assertOk()->assertSeeText('Linwood Studio applied to Paper fair.')
        ->assertSeeText('Open application')->assertSee($target);
    $this->get($target)->assertOk()->assertSee('id="application-'.$this->shop->id.'" open', false)->assertSee('Offer a space');
    $this->post($this->review, ['action' => 'offer', 'revision' => 1])->assertSessionHasNoErrors();

    $this->withSession($this->owner)->get($inbox)->assertOk()->assertSeeText('View application')->assertDontSee($target);
    $this->post($this->submit, ['action' => 'confirm', 'revision' => 2])->assertSessionHasNoErrors();
    $this->post($this->submit, ['action' => 'confirm', 'revision' => 2])->assertConflict();
    $this->withSession($this->org)->get($inbox)->assertOk()->assertSeeText('Linwood Studio confirmed for Paper fair.')->assertSee($target);
    $this->get($target)->assertOk()->assertSee('Assign booth')->assertSee('#booth-maker-'.$this->shop->id);
    $this->post($this->manage.'/booths', ['maker_id' => $this->shop->id, 'revision' => 1, 'booth' => 'A4'])->assertRedirect($boothPage);
    $this->get($boothPage)->assertOk()->assertSeeText('A4 · current');

    $this->withSession($this->owner)->get($this->apply)->assertOk()->assertSeeText('Booth A4');
    $outsider = Identity::create(['email' => 'visitor@example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $outsider->id])->get($public)->assertOk()->assertSeeText('Linwood Studio')->assertSeeText('Booth A4');
    $this->get($inbox)->assertOk()->assertDontSee($target);
    $this->get($target)->assertNotFound();

    MarketOrganizer::where('identity_id', $this->organizer->id)->update(['status' => 'declined']);
    $this->withSession($this->org)->get($inbox)->assertOk()->assertDontSeeText('Linwood Studio confirmed for Paper fair.');
    $this->get($target)->assertNotFound();
});

test('a replaced date removes the organizer alert and closes its old application link', function () {
    $this->withSession($this->org)->post($this->manage.'/settings', $this->settings)->assertSessionHasNoErrors();
    $this->withSession($this->owner)->post($this->submit, $this->form)->assertSessionHasNoErrors();
    $target = $this->manage.'?application='.$this->shop->id.'#application-'.$this->shop->id;
    $inbox = $this->host.'/account/notifications';
    $this->withSession($this->org)->get($inbox)->assertOk()->assertSee($target);
    $replacement = $this->market->replicate()->fill(['slug' => 'paper-fair-new-date']);
    $replacement->save();
    $this->market->update(['superseded_by_market_id' => $replacement->id]);
    $this->get($inbox)->assertOk()->assertDontSee($target)->assertDontSeeText('Linwood Studio applied to Paper fair.');
    $this->get($target)->assertNotFound();
});

test('a cancellation notice closes intake even for a form loaded while the date was open', function () {
    $this->withSession($this->org)->post($this->manage.'/settings', $this->settings)->assertRedirect()->assertSessionHasNoErrors();
    $this->withSession($this->owner)->get($this->apply)->assertOk()->assertSeeText('Send application');

    DB::transaction(fn () => app(MarketNotices::class)->save('market:'.$this->market->id, $this->market->id,
        ['notice_text' => 'Weather closure', 'notice_type' => 'cancelled'], false));

    $this->get($this->apply)->assertOk()->assertSeeText('The organizer cancelled this date.')
        ->assertDontSeeText('Send application')->assertDontSeeText('Save private draft');
    $this->post($this->submit, $this->form)->assertConflict();
    $this->post($this->submit, [...$this->form, 'action' => 'draft'])->assertConflict();
    expect($this->market->fresh()->status)->toBe('published')
        ->and(MakerApplication::count())->toBe(0)->and($this->market->makers()->count())->toBe(0);
});

test('a cancelled date keeps the submitted answers and lets an owner release an offer but never confirm it', function () {
    $this->withSession($this->org)->post($this->manage.'/settings', $this->settings)->assertRedirect()->assertSessionHasNoErrors();
    $this->withSession($this->owner)->post($this->submit, $this->form)->assertRedirect()->assertSessionHasNoErrors();
    $this->withSession($this->org)->post($this->review, ['action' => 'offer', 'revision' => 1])->assertRedirect()->assertSessionHasNoErrors();
    $offer = MakerApplication::sole();
    $this->withSession($this->owner)->get($this->apply)->assertOk()->assertSeeText('Confirm my attendance');

    DB::transaction(fn () => app(MarketNotices::class)->save('market:'.$this->market->id, $this->market->id,
        ['notice_text' => 'Weather closure', 'notice_type' => 'cancelled'], false));

    $this->get($this->apply)->assertOk()->assertSeeText($this->form['statement'])
        ->assertDontSeeText('Confirm my attendance')->assertSeeText('Confirm withdrawal');
    $this->post($this->submit, ['action' => 'confirm', 'revision' => $offer->revision])->assertConflict();
    expect($offer->fresh()->status)->toBe('offered')->and($this->market->makers()->count())->toBe(0);
    $this->post($this->submit, ['action' => 'withdraw', 'revision' => $offer->revision])->assertRedirect()->assertSessionHasNoErrors();
    expect($offer->fresh()->status)->toBe('withdrawn')->and($offer->fresh()->submission)->toBe($offer->submission)
        ->and($this->market->makers()->count())->toBe(0);
});

test('a local deadline closes intake, preserves revision requests and prevents a stale offer after a venue change', function () {
    $deadline = now()->addDay()->timezone($this->market->timezone)->format('Y-m-d\TH:i');
    $this->withSession($this->org)->post($this->manage.'/settings', [...$this->settings, 'closes_at' => $deadline])->assertSessionHasNoErrors();
    expect(MarketCall::sole()->closes_at->timestamp)->toBe(now()->addDay()->startOfMinute()->timestamp);
    $this->withSession($this->owner)->post($this->submit, $this->form)->assertSessionHasNoErrors();
    $this->market->update(['address' => 'A new street']);
    $this->withSession($this->org)->post($this->review, ['action' => 'offer', 'revision' => 1])->assertConflict();
    $this->post($this->review, ['action' => 'revision', 'feedback' => 'Check the new address', 'revision' => 1])->assertSessionHasNoErrors();
    $this->travel(2)->days();
    expect(MarketCall::sole()->accepting($this->market))->toBeFalse();
    $this->withSession($this->owner)->post($this->submit, [...$this->form, 'revision' => 2])->assertConflict();
    $this->form['event_version'] = app(MarketApplications::class)->eventVersion($this->market);
    $this->post($this->submit, [...$this->form, 'revision' => 2, 'action' => 'draft'])->assertSessionHasNoErrors();
    $this->get($this->apply)->assertOk()->assertSee('Check the new address')->assertSee('Send application');
    $this->post($this->submit, [...$this->form, 'revision' => 3])->assertSessionHasNoErrors();
    $this->withSession($this->org)->post($this->review, ['action' => 'offer', 'revision' => 4])->assertSessionHasNoErrors();
    $other = Maker::create(['name' => 'The Press', 'slug' => 'the-press', 'city' => 'Easley', 'story' => 'Ink', 'status' => 'approved']);
    $this->post($this->host.'/organizer/markets/'.$this->market->id.'/makers', ['maker_id' => $other->id, 'action' => 'invite'])->assertConflict();
    $this->withSession($this->owner)->post($this->submit, ['action' => 'withdraw', 'revision' => 5])->assertSessionHasNoErrors();
    $this->post($this->submit, [...$this->form, 'revision' => 6])->assertConflict();
    expect(app(MarketApplications::class)->reserved($this->market->id))->toBe(0);
});

test('an organizer cannot review their own shop or assign the same booth through another roster form', function () {
    $this->withSession($this->org)->post($this->manage.'/settings', $this->settings)->assertSessionHasNoErrors();
    $this->withSession($this->owner)->post($this->submit, [...$this->form, 'agree' => '0'])->assertSessionHasErrors('agree');
    $this->post($this->submit, $this->form)->assertSessionHasNoErrors();
    Membership::create(['maker_id' => $this->shop->id, 'identity_id' => $this->organizer->id, 'role' => 'owner', 'active' => true]);
    $this->withSession($this->org)->post($this->review, ['action' => 'offer', 'revision' => 1])->assertForbidden();
    $this->get($this->manage)->assertDontSee('Letterpress stationery')->assertSee('Another organizer');
    $this->post($this->manage.'/settings', [...$this->settings, 'revision' => 1, 'capacity' => 5])->assertSessionHasNoErrors();
    $url = $this->host.'/organizer/markets/'.$this->market->id.'/makers';
    $this->post($url, ['action' => 'invite', 'maker_id' => $this->shop->id])->assertConflict();
    $a = Maker::create(['name' => 'One', 'slug' => 'one', 'status' => 'approved', 'city' => 'Easley', 'story' => 'Paper']);
    $b = Maker::create(['name' => 'Two', 'slug' => 'two', 'status' => 'approved', 'city' => 'Easley', 'story' => 'Paper']);
    $this->market->makers()->attach($a, ['status' => 'approved', 'booth' => 'A2']);
    $this->market->makers()->attach($b, ['status' => 'approved']);
    $this->post($url, ['action' => 'booth', 'maker_id' => $b->id, 'booth' => 'a2'])->assertConflict();
    $this->postJson($this->manage.'/booths', ['maker_id' => $b->id, 'revision' => 2, 'booth' => 'A2'])->assertConflict();
});

test('a canceled date keeps organizer history and rejects decisions and booth changes from open forms', function () {
    if (getenv('CANCELED_DESK_FIXTURES')) {
        config(['marketplace.basket_design_preview' => true]);
        $this->withVite();
    }
    $capture = function ($response, string $name): void {
        if (getenv('CANCELED_DESK_FIXTURES')) {
            $directory = storage_path('framework/testing/basket-review');
            \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
            file_put_contents($directory.'/canceled-desk-'.$name.'.html', $response->getContent());
        }
    };
    $this->withSession($this->org)->post($this->manage.'/settings', [...$this->settings, 'capacity' => 3])->assertSessionHasNoErrors();
    $this->withSession($this->owner)->post($this->submit, $this->form)->assertSessionHasNoErrors();
    $booked = Maker::create(['name' => 'Fern Studio', 'slug' => 'fern-studio', 'city' => 'Easley',
        'story' => 'Handmade pottery', 'status' => 'approved']);
    $this->market->makers()->attach($booked->id, ['status' => 'approved', 'booth' => 'A2']);
    $target = $this->manage.'?application='.$this->shop->id.'#application-'.$this->shop->id;
    $this->withSession($this->org);
    $open = $this->get($target)->assertOk()->assertSeeText('Offer a space')->assertSeeText('Save booth');
    $capture($open, 'open');

    $editor = $this->host.'/organizer/markets/'.$this->market->id.'/design';
    $this->post($editor, ['notice_text' => 'Weather closure', 'notice_type' => 'cancelled'])->assertForbidden();
    $administrator = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    config(['marketplace.operator_user_ids' => [$administrator->id]]);
    app(\App\Services\Marketplace\CoordinatorAccess::class)->assign($administrator, $this->organizer->id, 'date:'.$this->market->id, true);
    $this->get($editor)->assertOk()->assertSee('name="notice_keep_closed" value="1"', false);
    $this->post($editor, ['notice_text' => 'Weather closure', 'notice_type' => 'cancelled', 'notice_keep_closed' => '1',
        'notice_until' => now($this->market->timezone)->toDateString()])->assertRedirect()->assertSessionHasNoErrors();
    $notice = Operation::where('kind', 'market_announcement')->sole();
    expect($notice->payload['expires'])->toBe($this->market->ends_at->timestamp);
    // Display metadata cannot reopen the date after the organizer has chosen to keep it closed.
    $notice->update(['payload' => [...$notice->payload, 'expires' => now()->addHours(4)->timestamp]]);
    $this->travel(2)->days();

    $closed = $this->get($target)->assertOk();
    $capture($closed, 'closed');
    $closed->assertSeeText('Date canceled.')->assertSeeText('Letterpress stationery')->assertSeeText('Fern Studio · A2')
        ->assertDontSeeText('Offer a space')->assertDontSeeText('Save booth')->assertDontSeeText('Open map & check-in');
    $this->get($this->manage.'?queue=review')->assertOk()->assertSeeText('Letterpress stationery')->assertDontSee('Application queues');
    $this->from($target)->post($this->review, ['action' => 'offer', 'revision' => 1])
        ->assertRedirect($target)->assertSessionHasErrors('market');
    $this->postJson($this->review, ['action' => 'revision', 'revision' => 1, 'feedback' => 'Try again tomorrow'])
        ->assertUnprocessable()->assertJsonValidationErrors('market');
    $this->postJson($this->manage.'/booths', ['maker_id' => $booked->id, 'booth' => 'A4', 'previous' => 'A2', 'revision' => 1])
        ->assertUnprocessable()->assertJsonValidationErrors('market');
    $this->postJson($this->manage.'/settings', ['mode' => 'invite', 'revision' => 1])
        ->assertUnprocessable()->assertJsonValidationErrors('market');
    expect($this->market->makers()->sole()->pivot->booth)->toBe('A2');
    expect(MakerApplication::sole()->status)->toBe('submitted')->and(MarketCall::sole()->revision)->toBe(1);
    $this->assertDatabaseMissing('marketplace_customer_notifications', ['kind' => 'application_result', 'identity_id' => $this->member->id]);
    $maker = $this->withSession($this->owner)->get($this->apply)->assertOk()->assertSeeText('The organizer cancelled this date.')
        ->assertSeeText('Letterpress stationery')->assertDontSeeText('Confirm my attendance');
    $capture($maker, 'maker');
    $this->flushSession();
    $shopper = $this->get($this->host.'/markets/'.$this->market->slug)->assertOk()->assertSeeText('Canceled date')
        ->assertDontSeeText('Add to Google Calendar')->assertDontSeeText('Shop this market')->assertDontSeeText('Get directions');
    $capture($shopper, 'shopper');

    DB::transaction(fn () => app(MarketNotices::class)->save('market:'.$this->market->id, $this->market->id, [], true));
    $this->withSession($this->org)->get($target)->assertOk()->assertSeeText('Offer a space')->assertSeeText('Save booth');
});

test('only fully paid confirmed booths enter the opt-in event estimate with the applicable cap', function () {
    $this->withSession($this->org)->post($this->manage.'/settings', $this->settings)->assertSessionHasNoErrors();
    $plan = app(MarketPlan::class);
    $this->get($this->manage)->assertOk()->assertSee('Your first enrolled event is free.')->assertDontSee('$149');
    $offer = $plan->quote($this->market->id, $this->organizer->id);
    $plan->enroll($this->market->id, $this->organizer, 0, $offer['fingerprint'], $offer['payer']);
    $second = $this->market->replicate();
    $second->slug = 'second-fair';
    $second->save();
    MarketOrganizer::create(['market_id' => $second->id, 'identity_id' => $this->organizer->id, 'status' => 'approved', 'requested_name' => 'Second fair']);
    foreach ([['confirmed', 0, 0], ['confirmed', 1000, 500], ['invited', 1000, 1000]] as [$status,$fee,$paid]) {
        VendorAccount::create(['market_id' => $second->id, 'name' => 'Pending', 'status' => $status, 'fee_cents' => $fee, 'paid_cents' => $paid]);
    }
    expect($plan->quote($second->id, $this->organizer->id)['paid'])->toBe(0);
    foreach (range(1, 52) as $id) {
        VendorAccount::create(['market_id' => $second->id, 'name' => 'Shop '.$id, 'status' => 'confirmed', 'fee_cents' => 1000, 'paid_cents' => 1000]);
    }
    $quote = $plan->quote($second->id, $this->organizer->id);
    expect($quote['paid'])->toBe(52)->and($quote['cents'])->toBe(5200)->and($quote['cap'])->toBe(7500)
        ->and(MarketPlan::price(52, true, false))->toBe(3000)->and(MarketPlan::price(2, true, false))->toBe(150);
    $this->get($this->host.'/organizer/markets/'.$second->id.'/applications')->assertOk()->assertSee('$52.00')->assertSee('$75.00');
});

test('booking offers reject stale terms even when the cap is unchanged and preserve enrollment after HQ updates', function () {
    $actor = User::factory()->create();
    PilotPolicy::publish(['first_event_free' => false], 1, $actor);
    $url = $this->host.'/organizer/markets/'.$this->market->id.'/payments';
    $plans = app(MarketPlan::class);
    $quote = fn () => $plans->quote($this->market->id, $this->organizer->id);
    $this->withSession($this->org)->get($url)->assertOk()->assertSee('2.5% online')->assertSee('Vendor pays')->assertSee('$75.00');
    $form = ['action' => 'enroll', 'agree' => 1, 'maximum' => 7500, 'payer' => 'split', 'fingerprint' => $quote()['fingerprint']];
    $this->post($url, ['payer' => 'other'] + $form)->assertSessionHasErrors('payer');
    PilotPolicy::publish(['booth_bps' => 300], 2, $actor);
    $this->post($url, $form)->assertConflict();
    $form['fingerprint'] = $quote()['fingerprint'];
    $this->withSession($this->owner)->post($url, $form)->assertNotFound();
    $this->withSession($this->org)->post($url, $form)->assertRedirect()->assertSessionHasNoErrors();
    $this->post($url, $form)->assertConflict();
    PilotPolicy::publish(['booth_bps' => 350, 'booth_cap_cents' => 9000, 'offline_cents' => 135], 3, $actor);
    expect($quote())->toMatchArray(['terms' => 'pilot-2', 'version' => 3, 'payer' => 'split', 'bps' => 300, 'cap' => 7500, 'offline_cents' => 100]);
    $this->get($url)->assertOk()->assertSee('3% online')->assertSee('Split equally')->assertDontSee('Enroll this event');
});

test('one hundred online bookings share one cap across deposits and balances without booking revenue', function () {
    PilotPolicy::publish(['first_event_free' => false], 1, User::factory()->create());
    $market = $this->market->id;
    $plans = app(MarketPlan::class);
    $terms = $plans->quote($market, $this->organizer->id);
    $plans->enroll($market, $this->organizer, 7500, $terms['fingerprint'], $terms['payer']);
    foreach (range(1, 100) as $i) {
        VendorAccount::create(['market_id' => $market, 'name' => 'Craft '.$i, 'status' => 'confirmed',
            'fee_cents' => 10000, 'paid_cents' => 10000, 'ledger' => [
                ['kind' => 'payment', 'method' => 'square', 'cents' => 2500],
                ['kind' => 'payment', 'method' => 'square', 'cents' => 7500],
            ]]);
    }
    $quote = $plans->quote($market, $this->organizer->id);
    expect($quote)->toMatchArray(['paid' => 100, 'cents' => 7500, 'gross' => 25000, 'vendor_credit' => 17500, 'organizer_credit' => 0])
        ->and(array_unique(array_column($quote['rows'], 'vendor_credit')))->toBe([175])
        ->and(app(MarketProgramHq::class)->snapshot())->toMatchArray(['volume' => 1000000, 'pilot_estimate' => 7500, 'pilot_collected' => null, 'pilot_vendor_credits' => 17500]);
    $this->withSession($this->org)->get($this->host.'/organizer/markets/'.$market.'/payments')
        ->assertOk()->assertSee('$175.00 vendors')->assertSee('Craft 25')->assertSee('$1.75 credit')->assertSee('No credits have been issued.');
    expect(Operation::where('kind', 'booth_sandbox_credit')->exists())->toBeFalse();
});

test('a pilot-1 enrollment stays on its original rate even for verified online payments', function () {
    $market = $this->market->id;
    Operation::create(['uuid' => (string) Str::uuid(), 'kind' => 'event_pilot', 'subject_id' => $market, 'status' => 'enrolled',
        'payload' => ['identity_id' => $this->organizer->id, 'key' => 'organizer-'.$this->organizer->id,
            'discount' => false, 'free' => false, 'terms' => 'pilot-1', 'cap' => 4000]]);
    VendorAccount::create(['market_id' => $market, 'name' => 'Craft', 'status' => 'confirmed',
        'paid_cents' => 10000, 'fee_cents' => 10000, 'ledger' => [['kind' => 'payment', 'method' => 'square', 'cents' => 10000]]]);
    expect(app(MarketPlan::class)->quote($market, $this->organizer->id))->toMatchArray(['cents' => 100, 'cap' => 4000, 'vendor_credit' => 0]);
    $this->withSession($this->org)->get($this->host.'/organizer/markets/'.$market.'/payments')
        ->assertOk()->assertSee('Your original rate is $1.00')->assertSee('$40.00')->assertDontSee('2.5% online');
});

test('mixed tender credits stay proportional to the cent regardless of query order or payment splits', function () {
    $terms = ['terms' => 'pilot-2', 'free' => false, 'cap' => 250, 'bps' => 250, 'offline_cents' => 100, 'payer' => 'vendor'];
    $booths = [];
    foreach ([1 => 10000, 2 => 6000, 3 => 10000] as $id => $fee) {
        $ledger = [['kind' => 'payment', 'method' => 'square', 'cents' => $fee]];
        if ($id === 3) {
            $ledger[] = ['kind' => 'refund', 'method' => 'square', 'cents' => $fee];
            $ledger[] = ['kind' => 'payment', 'method' => 'cash', 'cents' => $fee];
        }
        $booths[] = new VendorAccount(['id' => $id, 'fee_cents' => $fee, 'ledger' => $ledger]);
    }
    $fees = BoothFees::estimate($terms, $booths);
    expect($fees)->toMatchArray(['cents' => 250, 'gross' => 500, 'vendor_credit' => 200, 'organizer_credit' => 50])
        ->and(array_column($fees['rows'], 'vendor_credit'))->toBe([125, 75, 0])
        ->and(BoothFees::charge(['payer' => 'split'] + $terms, 7000, true))->toBe(['vendor' => 87, 'organizer' => 88])
        ->and(BoothFees::charge(['payer' => 'organizer'] + $terms, 7000, true))->toBe(['vendor' => 0, 'organizer' => 175])
        ->and(BoothFees::estimate(['free' => true] + $terms, $booths)['gross'])->toBe(0)
        ->and(BoothFees::estimate(['cap' => 0] + $terms, $booths)['gross'])->toBe(0);
    foreach (array_keys(BoothFees::PAYERS) as $payer) {
        foreach ([1, 23, 127, 251, 499, 510] as $cap) {
            $policy = compact('payer', 'cap') + $terms;
            $fees = BoothFees::estimate($policy, $booths);
            expect($fees)->toBe(BoothFees::estimate($policy, array_reverse($booths)))
                ->and($fees['cents'])->toBe(min(500, $cap))
                ->and($fees['vendor_credit'] + $fees['organizer_credit'])->toBe(500 - $fees['cents']);
        }
    }
});

test('declining a dated application shares only the decision and feedback and grants no booth', function () {
    $this->withSession($this->org)->post($this->manage.'/settings', $this->settings)->assertSessionHasNoErrors();
    $this->withSession($this->owner)->post($this->submit, $this->form)->assertSessionHasNoErrors();
    $this->withSession($this->org)->get($this->manage)->assertOk()->assertSee('Offer a space')->assertSee('Decline');
    $this->post($this->review, ['action' => 'score', 'revision' => 1, 'score' => 4, 'note' => 'Private jury note'])->assertSessionHasNoErrors();
    $decision = ['action' => 'decline', 'revision' => 2, 'feedback' => 'Our stationery section is full for this date.'];
    $this->post($this->review, $decision)->assertSessionHasNoErrors();
    $this->post($this->review, $decision)->assertConflict();
    $this->withSession($this->owner)->get($this->apply)->assertOk()->assertSee('Declined')->assertSee($decision['feedback'])
        ->assertDontSee('Private jury note')->assertDontSee('Confirm my attendance');
    $this->post($this->submit, ['action' => 'confirm', 'revision' => 3])->assertConflict();
    expect(MakerApplication::sole()->status)->toBe('declined')
        ->and($this->shop->fresh()->status)->toBe('approved')
        ->and($this->market->makers()->count())->toBe(0);
});
