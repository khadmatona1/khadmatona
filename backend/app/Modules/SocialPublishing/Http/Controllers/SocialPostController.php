<?php

namespace App\Modules\SocialPublishing\Http\Controllers;

use App\Core\Support\Http\ApiResponse;
use App\Models\User;
use App\Modules\SocialPublishing\Application\PostMediaStore;
use App\Modules\SocialPublishing\Application\SocialPostService;
use App\Modules\SocialPublishing\Domain\Contracts\SocialAccountRepositoryInterface;
use App\Modules\SocialPublishing\Domain\Contracts\SocialPostRepositoryInterface;
use App\Modules\SocialPublishing\Domain\Enums\PostStatus;
use App\Modules\SocialPublishing\Domain\Enums\SocialPlatform;
use App\Modules\SocialPublishing\Domain\Models\SocialPost;
use App\Modules\SocialPublishing\Http\Requests\ListSocialPostsRequest;
use App\Modules\SocialPublishing\Http\Requests\SaveSocialPostRequest;
use App\Modules\SocialPublishing\Http\Requests\UploadPostMediaRequest;
use App\Modules\SocialPublishing\Http\Resources\SocialPostResource;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;

/** Free Instagram posts: the planning calendar, the list and the composer. */
class SocialPostController
{
    public function __construct(
        private readonly SocialPostRepositoryInterface $posts,
        private readonly SocialAccountRepositoryInterface $accounts,
        private readonly SocialPostService $service,
        private readonly PostMediaStore $media,
    ) {}

    public function index(ListSocialPostsRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $from = isset($validated['from']) ? CarbonImmutable::parse($validated['from']) : now()->toImmutable()->startOfMonth()->subWeek();
        $to = isset($validated['to']) ? CarbonImmutable::parse($validated['to']) : now()->toImmutable()->endOfMonth()->addWeek();
        abort_if($from->diffInDays($to) > 100, 422, 'Période trop longue.');

        $status = isset($validated['status']) ? PostStatus::from($validated['status']) : null;
        $posts = $this->posts->forCalendar($from, $to, $status);
        $this->loadAuthors($posts);

        $account = $this->accounts->forPlatform(SocialPlatform::Instagram);

        return ApiResponse::success([
            'posts' => SocialPostResource::collection($posts)->resolve(),
            'counts' => $this->posts->counts(now()->startOfMonth(), now()->endOfMonth()),
            'account' => [
                'connected' => $account !== null,
                'usable' => $account?->isUsable() ?? false,
                'name' => $account?->name,
            ],
        ]);
    }

    public function show(SocialPost $post): JsonResponse
    {
        return ApiResponse::success($this->resource($post));
    }

    public function store(SaveSocialPostRequest $request): JsonResponse
    {
        $post = $this->service->create((int) $request->user()->id, $request->validated());

        return ApiResponse::success($this->resource($post), status: 201);
    }

    public function update(SaveSocialPostRequest $request, SocialPost $post): JsonResponse
    {
        return ApiResponse::success($this->resource($this->service->update($post, $request->validated())));
    }

    public function destroy(SocialPost $post): JsonResponse
    {
        $this->service->delete($post);

        return ApiResponse::success(null);
    }

    public function retry(SocialPost $post): JsonResponse
    {
        return ApiResponse::success($this->resource($this->service->retry($post)), status: 202);
    }

    /** How the browser should upload one photo or video. */
    public function uploadTicket(): JsonResponse
    {
        return ApiResponse::success($this->media->uploadTicket());
    }

    public function upload(UploadPostMediaRequest $request): JsonResponse
    {
        abort_if($this->media->usesCloudinary(), 409, 'Utilisez le téléversement direct.');

        $item = $this->media->storeLocally($request->file('file'));

        return ApiResponse::success($item + ['preview_url' => $this->media->previewUrl($item)], status: 201);
    }

    /** @return array<string, mixed> */
    private function resource(SocialPost $post): array
    {
        $this->loadAuthors(collect([$post]));

        return (new SocialPostResource($post))->resolve();
    }

    /** @param  Collection<int, SocialPost>  $posts */
    private function loadAuthors(Collection $posts): void
    {
        $ids = $posts->pluck('created_by')->filter()->unique()->values()->all();
        SocialPostResource::$authors = $ids === [] ? [] : User::whereIn('id', $ids)->pluck('name', 'id')->all();
    }
}
