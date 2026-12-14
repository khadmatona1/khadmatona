<?php

namespace App\Modules\WhatsApp\Http\Controllers;

use App\Core\Support\Http\ApiResponse;
use App\Modules\WhatsApp\Application\Agent\AgentPrompt;
use App\Modules\WhatsApp\Application\Agent\AiAgent;
use App\Modules\WhatsApp\Application\Agent\AiBudget;
use App\Modules\WhatsApp\Application\LeadBot\LeadBot;
use App\Modules\WhatsApp\Application\LeadBot\LeadBotTexts;
use App\Modules\WhatsApp\Domain\Contracts\AgentBrain;
use App\Modules\WhatsApp\Domain\Contracts\SpeechToText;
use App\Modules\WhatsApp\Domain\Contracts\TextToSpeech;
use App\Modules\WhatsApp\Domain\Models\BotFile;
use App\Modules\WhatsApp\Domain\Models\BotSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The owner's "Bot WhatsApp" page: switch the bot on/off, choose its hours,
 * edit every text it sends, and upload the PDF it sends with its thank-you.
 */
class BotSettingsController
{
    /** WhatsApp accepts documents up to 100 MB; a catalogue rarely needs more than this. */
    private const PDF_MAX_KB = 15 * 1024;

    public function show(): JsonResponse
    {
        return ApiResponse::success($this->payload(BotSettings::editable()));
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'enabled' => ['sometimes', 'boolean'],
            'hours' => ['sometimes', Rule::in(['always', 'evening'])],
            'texts' => ['sometimes', 'array'],
            'texts.*' => ['nullable', 'string', 'max:'.LeadBotTexts::MAX_LENGTH],
            'pdf_send' => ['sometimes', 'boolean'],
            'pdf_caption' => ['sometimes', 'nullable', 'string', 'max:500'],
            'ai_enabled' => ['sometimes', 'boolean'],
            'ai_model' => ['sometimes', Rule::in(array_keys(AiBudget::MODELS))],
            'ai_cap_mad' => ['sometimes', 'integer', 'min:0', 'max:5000'],
            'ai_scope' => ['sometimes', Rule::in(['meta', 'all'])],
            'ai_instructions' => ['sometimes', 'nullable', 'string', 'max:'.AgentPrompt::MAX_INSTRUCTIONS],
            'ai_voice_replies' => ['sometimes', 'boolean'],
            'ai_voice_id' => ['sometimes', 'nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'],
        ]);

        $settings = BotSettings::editable();

        if (array_key_exists('texts', $data)) {
            // Keep only known keys, and only texts that differ from the default.
            $texts = [];
            foreach (LeadBotTexts::EDITABLE as $key => [, , $default]) {
                $value = $data['texts'][$key] ?? null;
                if (is_string($value) && trim($value) !== '' && trim($value) !== trim($default)) {
                    $texts[$key] = $value;
                }
            }
            $data['texts'] = $texts ?: null;
        }

        $settings->fill($data)->save();

        return ApiResponse::success($this->payload($settings->fresh()));
    }

    public function uploadPdf(Request $request): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:pdf', 'max:'.self::PDF_MAX_KB]]);
        $file = $request->file('file');
        $settings = BotSettings::editable();
        $token = Str::random(48);

        DB::transaction(function () use ($settings, $file, $token) {
            if ($settings->pdf_token) {
                BotFile::where('token', $settings->pdf_token)->delete();
            }
            BotFile::create(['token' => $token, 'content' => file_get_contents($file->getRealPath())]);
            $settings->fill([
                'pdf_token' => $token,
                'pdf_name' => Str::limit($file->getClientOriginalName(), 110, ''),
                'pdf_size' => $file->getSize(),
            ])->save();
        });

        return ApiResponse::success($this->payload($settings->fresh()));
    }

    public function deletePdf(): JsonResponse
    {
        $settings = BotSettings::editable();
        if ($settings->pdf_token) {
            BotFile::where('token', $settings->pdf_token)->delete();
        }
        $settings->fill(['pdf_token' => null, 'pdf_name' => null, 'pdf_size' => null])->save();

        return ApiResponse::success($this->payload($settings->fresh()));
    }

    /** Public, unguessable link WhatsApp downloads the PDF from (also the owner's preview). */
    public function file(string $token): Response
    {
        $file = BotFile::where('token', $token)->first();
        if (! $file) {
            throw new NotFoundHttpException;
        }

        return response((string) $file->content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.(Str::slug(pathinfo((string) BotSettings::current()->pdf_name, PATHINFO_FILENAME)) ?: 'khadmatona').'.pdf"',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }

    /** A voice reply of the AI agent, downloaded by WhatsApp (public, the token is the secret). */
    public function voiceFile(string $token): Response
    {
        $file = BotFile::where('token', $token)->first();
        if (! $file || $token === BotSettings::current()->pdf_token) {
            throw new NotFoundHttpException;
        }

        return response((string) $file->content, 200, [
            'Content-Type' => 'audio/ogg',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }

    /** @return array<string, mixed> */
    private function payload(BotSettings $settings): array
    {
        $texts = $settings->texts ?? [];
        $budget = app(AiBudget::class);

        return [
            'enabled' => LeadBot::enabled(),
            'hours' => $settings->hours ?? (string) config('services.whatsapp.lead_bot.hours', 'always'),
            'office_opens' => (int) config('services.whatsapp.lead_bot.office_opens', 9),
            'office_closes' => (int) config('services.whatsapp.lead_bot.office_closes', 19),
            'texts' => collect(LeadBotTexts::EDITABLE)->map(fn (array $t, string $key) => [
                'key' => $key,
                'label' => $t[0],
                'help' => $t[1],
                'default' => $t[2],
                'value' => $texts[$key] ?? $t[2],
                'customized' => isset($texts[$key]),
            ])->values()->all(),
            'max_length' => LeadBotTexts::MAX_LENGTH,
            'pdf' => $settings->hasPdf() ? [
                'name' => $settings->pdf_name,
                'size' => $settings->pdf_size,
                'url' => $settings->pdfUrl(),
            ] : null,
            'pdf_send' => (bool) ($settings->pdf_send ?? true),
            'pdf_caption' => $settings->pdf_caption,
            'ai' => [
                'enabled' => (bool) $settings->ai_enabled,
                'configured' => app(AgentBrain::class)->isConfigured(),
                'voice_configured' => app(SpeechToText::class)->isConfigured(),
                'model' => app(AiAgent::class)->model(),
                'models' => collect(AiBudget::MODELS)->map(fn (string $label, string $id) => ['id' => $id, 'label' => $label])->values()->all(),
                'cap_mad' => $budget->capMad(),
                'spent_mad' => $budget->spentMad(),
                'month' => $budget->monthCounts(),
                'scope' => AiAgent::scope(),
                'instructions' => $settings->ai_instructions,
                'max_instructions' => AgentPrompt::MAX_INSTRUCTIONS,
                'voice_replies' => $settings->ai_voice_replies !== false,
                'voice_id' => $settings->ai_voice_id ?: config('services.elevenlabs.voice_id'),
                'voices' => app(TextToSpeech::class)->voices(),
            ],
        ];
    }
}
