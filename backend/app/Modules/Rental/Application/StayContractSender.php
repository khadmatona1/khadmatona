<?php

namespace App\Modules\Rental\Application;

use App\Core\Support\Contracts\CustomerMessenger;
use App\Core\Support\Contracts\PropertyDirectory;
use App\Core\Support\Phone\PhoneNumber;
use App\Modules\Rental\Domain\Models\Reservation;
use App\Modules\Rental\Domain\Models\StayContract;
use App\Modules\Rental\Notifications\StayContractReady;
use Illuminate\Support\Facades\Notification;

/** Sends a guest the link of their contract, by WhatsApp and by e-mail when we have one. */
class StayContractSender
{
    /** Country codes whose guests are written to in Arabic (Gulf, Egypt, Jordan...). */
    private const ARABIC = ['20', '218', '249', '961', '962', '963', '964', '965', '966', '967', '968', '970', '971', '973', '974'];

    private const FRENCH = ['212', '213', '216', '221', '225', '32', '33', '352', '41'];

    public function __construct(
        private readonly CustomerMessenger $messenger,
        private readonly PropertyDirectory $properties,
        private readonly StayContractService $contracts,
    ) {}

    public function send(int $contractId): void
    {
        $contract = StayContract::query()->with(['reservation', 'bookingRequest'])->find($contractId);
        if (! $contract || ! $this->contracts->canSend($contract)) {
            return;
        }
        $stay = $contract->reservation;

        if (filled($stay->guest_phone)) {
            $status = $this->messenger->send($stay->guest_phone, $stay->guest_name, $this->message($contract), $this->template($contract));
            $contract->update([
                'whatsapp_status' => $status,
                'whatsapp_sent_at' => $status === CustomerMessenger::SENT ? now() : $contract->whatsapp_sent_at,
            ]);
        }

        if (filled($stay->guest_email)) {
            Notification::route('mail', $stay->guest_email)->notify(
                (new StayContractReady($stay->guest_name, $this->contracts->details($contract)['reference'], $contract->access_token))->locale($this->language($stay)),
            );
            $contract->update(['email_sent_at' => now()]);
        }
    }

    /** The message the guest gets; also what the team sends by hand. */
    public function message(StayContract $contract): string
    {
        $stay = $contract->reservation;
        $language = $this->language($stay);
        $key = $contract->isRegistration() ? 'stay_contract.message_registration' : 'stay_contract.message';
        $values = ['name' => $stay->guest_name, 'property' => $this->title($stay), 'dates' => $this->dates($stay), 'url' => $contract->url()];

        // Moroccan numbers: Arabic and French, we can't tell which one the guest reads.
        return $language === 'fr' && str_starts_with((string) PhoneNumber::toE164($stay->guest_phone), '+212')
            ? __($key, [...$values, 'url' => ''], 'ar')."\n\n".__($key, $values, 'fr')
            : __($key, $values, $language);
    }

    /** @return array{name: string, language: string, params: array<int, string>}|null */
    private function template(StayContract $contract): ?array
    {
        $name = config('services.whatsapp.stay_contract_template');
        $stay = $contract->reservation;

        return blank($name) ? null : [
            'name' => $name,
            'language' => (string) config('services.whatsapp.stay_contract_template_language'),
            'params' => [$stay->guest_name, $this->title($stay), $this->dates($stay), $contract->url()],
        ];
    }

    private function language(Reservation $stay): string
    {
        $phone = PhoneNumber::toE164($stay->guest_phone);
        if ($phone === null) {
            return 'fr';
        }
        $startsWith = fn (array $codes) => collect($codes)->contains(fn (string $code) => str_starts_with($phone, '+'.$code));

        return $startsWith(self::FRENCH) ? 'fr' : ($startsWith(self::ARABIC) ? 'ar' : 'en');
    }

    private function title(Reservation $stay): string
    {
        return $this->properties->titles([$stay->property_id])[$stay->property_id] ?? __('stay_contract.property');
    }

    private function dates(Reservation $stay): string
    {
        return $stay->check_in_date->format('d/m/Y').' - '.$stay->check_out_date->format('d/m/Y');
    }
}
