<?php

namespace App\Modules\Rental\Http\Controllers;

use App\Core\Support\Http\ApiResponse;
use App\Core\Support\Phone\PhoneNumber;
use App\Modules\Rental\Application\StayContractSender;
use App\Modules\Rental\Application\StayContractService;
use App\Modules\Rental\Domain\Models\Reservation;
use App\Modules\Rental\Domain\Models\StayContract;
use App\Modules\Rental\Infrastructure\StayContractFiles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** The team's side of a stay contract. The reservation binding already limits commercials to their properties. */
class ReservationContractController
{
    public function __construct(
        private readonly StayContractService $contracts,
        private readonly StayContractSender $sender,
        private readonly StayContractFiles $files,
    ) {}

    public function show(Reservation $reservation): JsonResponse
    {
        return ApiResponse::success($this->present($this->contracts->ensure($reservation)));
    }

    public function send(Reservation $reservation): JsonResponse
    {
        $contract = $this->contracts->ensure($reservation);
        abort_if($contract->isRegistration(), 422, __('stay_contract.airbnb_only_in_app'));
        $this->sender->send($contract->id);

        return ApiResponse::success($this->present($contract->refresh()));
    }

    public function file(Reservation $reservation, string $file): Response
    {
        $contract = StayContract::query()->where('reservation_id', $reservation->id)->firstOrFail();
        $stored = $this->files->read(match ($file) {
            'signature' => $contract->signature_path,
            'identity-front' => $contract->identity_document_path,
            default => $contract->identity_document_back_path,
        });
        abort_unless($stored !== null, 404);
        if ($file !== 'signature') {
            activity()->performedOn($contract)->causedBy(request()->user())->event('identity_viewed')->log('identity_viewed');
        }

        return response($stored['content'], 200, [
            'Content-Type' => $stored['mime'],
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function present(StayContract $contract): array
    {
        $contract->load(['reservation', 'bookingRequest']);
        $message = $this->sender->message($contract);
        $phone = PhoneNumber::toE164($contract->reservation->guest_phone);

        return [
            ...$this->contracts->details($contract),
            'url' => $contract->url(),
            'message' => $message,
            'whatsapp_url' => $phone && ! $contract->isRegistration() ? 'https://wa.me/'.ltrim($phone, '+').'?text='.rawurlencode($message) : null,
            'can_send' => $this->contracts->canSend($contract),
            'outdated' => $this->contracts->isOutdated($contract),
            'opened_at' => $contract->opened_at?->toIso8601String(),
            'whatsapp_sent_at' => $contract->whatsapp_sent_at?->toIso8601String(),
            'whatsapp_status' => $contract->whatsapp_status,
            'email_sent_at' => $contract->email_sent_at?->toIso8601String(),
            'identity_purged_at' => $contract->identity_purged_at?->toIso8601String(),
            'files' => array_keys(array_filter([
                'identity-front' => $contract->identity_document_path,
                'identity-back' => $contract->identity_document_back_path,
            ])),
        ];
    }
}
