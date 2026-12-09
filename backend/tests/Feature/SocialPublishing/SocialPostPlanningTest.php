<?php

use App\Core\Permissions\Database\Seeders\PermissionSeeder;
use App\Models\User;
use App\Modules\SocialPublishing\Application\Jobs\PublishSocialPostJob;
use App\Modules\SocialPublishing\Application\SocialPostPublisher;
use App\Modules\SocialPublishing\Domain\Enums\SocialAccountStatus;
use App\Modules\SocialPublishing\Domain\Models\SocialAccount;
use App\Modules\SocialPublishing\Domain\Models\SocialPost;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\Support\SocialPublishingTestHelpers as H;

beforeEach(function () {
    config([
        'filesystems.disks.cloudinary.cloud' => 'demo',
        'filesystems.disks.cloudinary.key' => 'KEY',
        'filesystems.disks.cloudinary.secret' => 'SECRET',
    ]);
    $this->seed(PermissionSeeder::class);
    Role::findOrCreate('Commercial');
    $this->admin = User::factory()->create();
    $this->admin->assignRole('Admin');
    $this->amina = User::factory()->create(['name' => 'Amina']);
    $this->amina->assignRole('Commercial');
    $this->amina->givePermissionTo('manage-social-posts');
});

function image(string $id = 'abc'): array
{
    return ['kind' => 'image', 'source' => 'cloudinary', 'ref' => "khadmatona/social-posts/{$id}"];
}

function video(string $id = 'vid'): array
{
    return ['kind' => 'video', 'source' => 'cloudinary', 'ref' => "khadmatona/social-posts/{$id}"];
}

test('only Admins and holders of the social permission reach post planning', function () {
    $other = User::factory()->create();
    $other->assignRole('Commercial');

    $this->actingAs($other)->getJson('/api/v1/social/posts')->assertForbidden();
    $this->actingAs($this->amina)->getJson('/api/v1/social/posts')->assertOk()->assertJsonPath('data.account.connected', false);
    $this->actingAs($this->admin)->getJson('/api/v1/social/posts')->assertOk();
});

test('the upload ticket is a signed Cloudinary upload into the posts folder', function () {
    $ticket = $this->actingAs($this->amina)->postJson('/api/v1/social/posts/upload-ticket')->assertOk()->json('data');

    expect($ticket['mode'])->toBe('cloudinary')
        ->and($ticket['upload_url'])->toBe('https://api.cloudinary.com/v1_1/demo/auto/upload')
        ->and($ticket['folder'])->toBe('khadmatona/social-posts')
        ->and($ticket['signature'])->toBe(sha1("folder=khadmatona/social-posts&timestamp={$ticket['timestamp']}SECRET"))
        ->and($ticket)->not->toHaveKey('api_secret');
});

test('a draft can be saved without an account, scheduling needs one', function () {
    $payload = ['type' => 'carousel', 'caption' => 'Villa #marrakech', 'media' => [image('a'), image('b')], 'action' => 'draft'];

    $this->actingAs($this->amina)->postJson('/api/v1/social/posts', $payload)
        ->assertCreated()
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.created_by.name', 'Amina')
        ->assertJsonPath('data.media.0.preview_url', 'https://res.cloudinary.com/demo/image/upload/c_fill,g_auto,ar_4:5,w_480/f_auto,q_auto/khadmatona/social-posts/a');

    $this->actingAs($this->amina)->postJson('/api/v1/social/posts', [...$payload, 'action' => 'schedule', 'scheduled_at' => now()->addDay()->toIso8601String()])
        ->assertStatus(409)->assertJsonPath('code', 'account_not_connected');
});

test('Instagram media rules are checked on save', function (string $type, array $media, string $code) {
    H::connectAccounts();

    $this->actingAs($this->amina)->postJson('/api/v1/social/posts', [
        'type' => $type, 'media' => $media, 'action' => 'schedule', 'scheduled_at' => now()->addDay()->toIso8601String(),
    ])->assertStatus(422)->assertJsonPath('code', $code);
})->with([
    'carousel of one' => ['carousel', [image()], 'media_rule_carousel'],
    'reel without video' => ['reel', [image()], 'media_rule_reel'],
    'photo with two images' => ['image', [image('a'), image('b')], 'media_rule_image'],
    'story with two files' => ['story', [image('a'), video()], 'media_rule_story'],
    'foreign media' => ['image', [['kind' => 'image', 'source' => 'cloudinary', 'ref' => 'other-folder/x']], 'invalid_media'],
]);

test('a schedule in the past and too many hashtags are refused', function () {
    H::connectAccounts();
    $base = ['type' => 'image', 'media' => [image()], 'action' => 'schedule'];

    $this->actingAs($this->amina)->postJson('/api/v1/social/posts', [...$base, 'scheduled_at' => now()->subHour()->toIso8601String()])
        ->assertStatus(422)->assertJsonPath('code', 'schedule_in_past');

    $this->actingAs($this->amina)->postJson('/api/v1/social/posts', [
        ...$base, 'scheduled_at' => now()->addHour()->toIso8601String(), 'caption' => implode(' ', array_map(fn ($i) => "#tag{$i}", range(1, 31))),
    ])->assertStatus(422)->assertJsonPath('code', 'too_many_hashtags');
});

test('a scheduled post is published by the scheduler when its time comes', function () {
    H::connectAccounts();
    H::fakeMeta(['graph.facebook.com/*/IGMEDIA1*' => Http::response(['permalink' => 'https://www.instagram.com/p/XYZ/'])]);

    $id = $this->actingAs($this->amina)->postJson('/api/v1/social/posts', [
        'type' => 'carousel', 'caption' => 'Villa', 'media' => [image('a'), image('b')], 'action' => 'schedule',
        'scheduled_at' => now()->addHour()->toIso8601String(),
    ])->assertCreated()->assertJsonPath('data.status', 'scheduled')->json('data.id');

    $this->artisan('social:publish-due')->assertSuccessful();
    expect(SocialPost::find($id)->status->value)->toBe('scheduled');

    $this->travel(61)->minutes();
    $this->artisan('social:publish-due')->assertSuccessful();

    $post = SocialPost::find($id);
    expect($post->status->value)->toBe('published')
        ->and($post->platform_post_id)->toBe('IGMEDIA1')
        ->and($post->permalink)->toBe('https://www.instagram.com/p/XYZ/');

    $children = collect(H::sentTo('/IG1/media'))->filter(fn ($r) => ($r->data()['is_carousel_item'] ?? null) === 'true');
    expect($children)->toHaveCount(2)
        ->and($children->first()->data()['image_url'])->toBe('https://res.cloudinary.com/demo/image/upload/c_fill,g_auto,ar_4:5,w_1080/cs_srgb,f_jpg,q_auto:good/khadmatona/social-posts/a');
    expect(H::sentTo('/IG1/media_publish'))->toHaveCount(1);
});

test('a Reel waits for Instagram to process the video, then publishes once', function () {
    Bus::fake([PublishSocialPostJob::class]);
    H::connectAccounts();
    H::fakeMeta(['graph.facebook.com/*/CONTAINER*' => Http::sequence()->push(['status_code' => 'IN_PROGRESS'])->push(['status_code' => 'FINISHED'])]);

    $id = $this->actingAs($this->amina)->postJson('/api/v1/social/posts', [
        'type' => 'reel', 'caption' => 'Visite', 'media' => [video()], 'action' => 'publish_now',
    ])->assertCreated()->assertJsonPath('data.status', 'publishing')->json('data.id');

    $publisher = app(SocialPostPublisher::class);
    expect($publisher->run($id))->toBe(SocialPostPublisher::PROCESSING_RECHECK_SECONDS);
    // A duplicate job can't jump the wait.
    expect($publisher->run($id))->toBeNull();
    expect(H::sentTo('/IG1/media_publish'))->toHaveCount(0);

    $this->travel(31)->seconds();
    expect($publisher->run($id))->toBeNull();
    expect(SocialPost::find($id)->status->value)->toBe('published');

    $create = H::sentTo('/IG1/media')[0]->data();
    expect($create['media_type'])->toBe('REELS')
        ->and($create['video_url'])->toBe('https://res.cloudinary.com/demo/video/upload/c_limit,w_1080/vc_h264,ac_aac,q_auto/khadmatona/social-posts/vid.mp4');
    $containers = collect(H::sentTo('/IG1/media'))->filter(fn ($r) => str_ends_with(parse_url($r->url(), PHP_URL_PATH), '/IG1/media'));
    expect($containers)->toHaveCount(1)
        ->and(H::sentTo('/IG1/media_publish'))->toHaveCount(1);
});

test('a Story is published as STORIES: a video as is, a photo cropped full screen', function (array $media, string $field, string $url) {
    Bus::fake([PublishSocialPostJob::class]);
    H::connectAccounts();
    H::fakeMeta(['graph.facebook.com/*/CONTAINER*' => Http::response(['status_code' => 'FINISHED'])]);

    $id = $this->actingAs($this->amina)->postJson('/api/v1/social/posts', [
        'type' => 'story', 'media' => $media, 'action' => 'publish_now',
    ])->assertCreated()->assertJsonPath('data.type', 'story')->json('data.id');

    expect(app(SocialPostPublisher::class)->run($id))->toBeNull();
    expect(SocialPost::find($id)->status->value)->toBe('published');

    $create = H::sentTo('/IG1/media')[0]->data();
    expect($create['media_type'])->toBe('STORIES')
        ->and($create[$field])->toBe($url)
        ->and($create)->not->toHaveKey('caption');
    expect(H::sentTo('/IG1/media_publish'))->toHaveCount(1);
})->with([
    'video, cut to 59 s' => [[video()], 'video_url', 'https://res.cloudinary.com/demo/video/upload/du_59/c_limit,w_1080/vc_h264,ac_aac,q_auto/khadmatona/social-posts/vid.mp4'],
    'photo' => [[image()], 'image_url', 'https://res.cloudinary.com/demo/image/upload/c_fill,g_auto,ar_9:16,w_1080/cs_srgb,f_jpg,q_auto:good/khadmatona/social-posts/abc'],
]);

test('a video is handed to Meta only once Cloudinary has finished building it', function () {
    Bus::fake([PublishSocialPostJob::class]);
    H::connectAccounts();
    H::fakeMeta(['res.cloudinary.com/*' => Http::sequence()
        ->push('', 200, ['Cache-Control' => 'private, no-transform, no-cache, no-store'])
        ->push('', 200, ['Cache-Control' => 'private, no-transform, max-age=2592000'])]);

    $id = $this->actingAs($this->amina)->postJson('/api/v1/social/posts', [
        'type' => 'story', 'media' => [video()], 'action' => 'publish_now',
    ])->assertCreated()->json('data.id');

    $publisher = app(SocialPostPublisher::class);
    expect($publisher->run($id))->toBe(SocialPostPublisher::PROCESSING_RECHECK_SECONDS);
    expect(H::sentTo('/IG1/media'))->toHaveCount(0);

    $this->travel(31)->seconds();
    expect($publisher->run($id))->toBeNull();
    expect(SocialPost::find($id)->status->value)->toBe('published');
});

test('a rejected post fails with a readable reason and can be retried', function () {
    H::connectAccounts();
    H::fakeMeta(['graph.facebook.com/*/IG1/media' => H::metaError(100)]);

    $id = $this->actingAs($this->amina)->postJson('/api/v1/social/posts', [
        'type' => 'image', 'media' => [image()], 'action' => 'publish_now',
    ])->assertCreated()->json('data.id');

    $post = SocialPost::find($id);
    expect($post->status->value)->toBe('failed')->and($post->error_code)->toBe('meta_rejected');

    $this->actingAs($this->amina)->putJson("/api/v1/social/posts/{$id}", [
        'type' => 'image', 'media' => [image()], 'action' => 'draft',
    ])->assertOk()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.error_code', null);

    SocialPost::whereKey($id)->update(['status' => 'failed']);
    Http::fake(['*' => Http::response([], 500)]);
    Bus::fake([PublishSocialPostJob::class]);
    $this->actingAs($this->amina)->postJson("/api/v1/social/posts/{$id}/retry")->assertStatus(202)->assertJsonPath('data.status', 'publishing');
    Bus::assertDispatched(PublishSocialPostJob::class);
});

test('a revoked token fails the post and flags the account', function () {
    H::connectAccounts();
    H::fakeMeta(['graph.facebook.com/*/IG1/content_publishing_limit*' => H::metaError(190)]);

    $id = $this->actingAs($this->amina)->postJson('/api/v1/social/posts', [
        'type' => 'image', 'media' => [image()], 'action' => 'publish_now',
    ])->assertCreated()->json('data.id');

    expect(SocialPost::find($id)->error_code)->toBe('token_invalid')
        ->and(SocialAccount::first()->status)->toBe(SocialAccountStatus::NeedsReconnect);
});

test('published posts cannot be edited and publishing ones cannot be deleted', function () {
    $post = SocialPost::create(['type' => 'image', 'media' => [image()], 'status' => 'published', 'crop' => '4:5']);
    $this->actingAs($this->amina)->putJson("/api/v1/social/posts/{$post->id}", ['type' => 'image', 'media' => [image()], 'action' => 'draft'])
        ->assertStatus(409)->assertJsonPath('code', 'post_not_editable');

    $post->update(['status' => 'publishing']);
    $this->actingAs($this->amina)->deleteJson("/api/v1/social/posts/{$post->id}")->assertStatus(409);

    $post->update(['status' => 'scheduled']);
    $this->actingAs($this->amina)->deleteJson("/api/v1/social/posts/{$post->id}")->assertOk();
    expect(SocialPost::count())->toBe(0);
});
