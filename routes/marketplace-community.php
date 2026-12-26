<?php

use App\Http\Controllers\Marketplace\CircleVoteController;
use App\Http\Controllers\Marketplace\CommunityController;
use App\Http\Controllers\Marketplace\CommunityPeopleController;
use App\Http\Controllers\Marketplace\SocialController;
use Illuminate\Support\Facades\Route;

Route::get('/maker/{id}/update', [CommunityController::class, 'makerUpdate'])->whereNumber('id')->name('maker.update');
Route::post('/maker/{id}/update', [CommunityController::class, 'storeMakerUpdate'])->whereNumber('id')->middleware('throttle:mm-community-entry')->name('maker.update.store');

Route::get('/organizer/markets/{id}/story', [CommunityController::class, 'organizerStory'])->whereNumber('id')->name('organizer.story');
Route::post('/organizer/markets/{id}/story', [CommunityController::class, 'storeOrganizerStory'])->whereNumber('id')->middleware('throttle:mm-community-entry')->name('organizer.story.store');

Route::post('/account/notifications/{key}/story', [CommunityController::class, 'openNotice'])
    ->where('key', '[a-f0-9]{64}')->middleware('throttle:60,1,mm-open-story')->name('account.notifications.story');

Route::prefix('/community')->name('community.')->group(function (): void {
    Route::get('/', [CommunityController::class, 'index'])->name('index');
    Route::get('/people', CommunityPeopleController::class)->middleware('throttle:60,1,mm-community-people')->name('people');
    Route::post('/people/{target}/follow', [CommunityPeopleController::class, 'follow'])
        ->where('target', '[1-9][0-9]{0,17}')->middleware('throttle:mm-social-friend')->name('people.follow');
    Route::get('/mine', [CommunityController::class, 'mine'])->name('mine');
    Route::get('/featured', [CommunityController::class, 'featured'])->name('featured');
    Route::get('/featured/{entry}/photo', [CommunityController::class, 'featuredPhoto'])->whereNumber('entry')->name('featured.photo');
    Route::post('/posts', [CommunityController::class, 'store'])->middleware('throttle:mm-community-entry')->name('store');
    Route::get('/posts/{entry}', [CommunityController::class, 'show'])->whereNumber('entry')->name('show');
    Route::post('/posts/{entry}/comments', [CommunityController::class, 'store'])->whereNumber('entry')->middleware('throttle:mm-community-entry')->name('reply');
    Route::get('/entries/{entry}', [CommunityController::class, 'permalink'])->whereNumber('entry')->name('permalink');
    Route::get('/entries/{entry}/photo', [CommunityController::class, 'photo'])->whereNumber('entry')->name('photo');
    Route::post('/entries/{entry}/vote', CircleVoteController::class)->whereNumber('entry')->middleware('throttle:mm-poll-vote')->name('vote');
    Route::post('/entries/{entry}/like', [CommunityController::class, 'like'])->whereNumber('entry')->middleware('throttle:mm-community-like')->name('like');
    Route::post('/entries/{entry}/report', [CommunityController::class, 'report'])->whereNumber('entry')->middleware('throttle:mm-community-report')->name('report');
    Route::post('/entries/{entry}/withdraw', [CommunityController::class, 'withdraw'])->whereNumber('entry')->name('withdraw');
    Route::post('/entries/{entry}/feature-permission', [CommunityController::class, 'consent'])->whereNumber('entry')->name('consent');
});

Route::prefix('/community/network')->name('social.')->controller(SocialController::class)->group(function (): void {
    Route::get('/', 'hub')->name('hub');
    Route::get('/me', 'myProfile')->name('me');
    Route::post('/profile/posts/{entry}', 'profilePost')->whereNumber('entry')->middleware('throttle:mm-profile-post')->name('profile.post');
    Route::post('/preferences', 'settings')->middleware('throttle:mm-social-settings')->name('settings');
    Route::post('/circles', 'create')->middleware('throttle:marketplace-circle-create')->name('create');
    Route::get('/circles/{id}', 'circle')->whereNumber('id')->name('circle');
    Route::post('/circles/{id}/members', 'change')->whereNumber('id')->middleware('throttle:mm-circle-members')->name('circle.change');
    Route::post('/circles/{id}/moderation', 'moderate')->whereNumber('id')->middleware('throttle:mm-circle-moderation')->name('circle.moderate');
    Route::get('/profiles/{kind}/{target}', 'profile')->whereIn('kind', ['person', 'maker'])->whereNumber('target')->name('profile');
    Route::post('/profiles/{kind}/{target}/friend', 'friendship')->whereIn('kind', ['person', 'maker'])->whereNumber('target')->middleware('throttle:mm-social-friend')->name('friend');
    Route::post('/reports/{kind}/{target}', 'report')->whereIn('kind', ['person', 'maker', 'circle', 'video'])->whereNumber('target')->middleware('throttle:mm-social-report')->name('report');
});
