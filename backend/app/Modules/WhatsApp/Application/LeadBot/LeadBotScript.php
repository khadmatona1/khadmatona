<?php

namespace App\Modules\WhatsApp\Application\LeadBot;

/**
 * Everything the lead bot says, in Darija, and the choices it offers. Each
 * choice has an id (what WhatsApp sends back when tapped), the label the
 * customer sees, and the CRM tag it adds. Change wording here only.
 *
 * WhatsApp limits: button title 20 chars, list row title 24, row
 * description 72, list button 20, max 3 buttons / 10 rows.
 */
final class LeadBotScript
{
    public const WELCOME = "مرحبا بيك ف KHADMATONA 👋\nباش نعاونوك بسرعة، جاوب غير على شي أسئلة صغار.\n\nواش باغي تشري، تكري ولا تبيع؟";

    /** The intent question alone (reminders and "please choose" repeats). */
    public const ASK_INTENT = 'واش باغي تشري، تكري ولا تبيع؟';

    public const ASK_TYPE = 'شنو نوع العقار؟';

    public const ASK_TYPE_SELL = 'شنو نوع العقار اللي باغي تبيع؟';

    public const ASK_ZONE = 'فين باغي يكون؟ ختار الحي 👇';

    public const ASK_ZONE_SELL = 'فين كاين العقار ديالك؟ 👇';

    public const ASK_ZONE_TEXT = 'كتب لينا سمية الحي ✍️';

    public const ASK_BUDGET_BUY = 'شحال الميزانية ديالك تقريبا؟ 💰';

    public const ASK_BUDGET_RENT = 'شحال باغي تخلص فالشهر تقريبا؟ 💰';

    public const ASK_NAME = "آخر حاجة: خلي لينا سميتك ونمرة التيليفون باش نعيطو ليك ✍️\n(إلا هي نفس نمرة الواتساب، كتب غير السمية)";

    /** The customer asks the price mid-way: the team answers, the bot takes their contact. */
    public const PRICE_ASKED = "الثمن كيتبدل على حسب العقار والبلاصة، والفريق ديالنا غادي يعطيك كاع التفاصيل 👌\nخلي لينا سميتك ونمرة التيليفون باش نعيطو ليك ✍️\n(إلا هي نفس نمرة الواتساب، كتب غير السمية)";

    public const DONE = "شكرا %s 🙏\nتوصلنا بالطلب ديالك، وواحد من الفريق ديالنا غادي يتواصل معاك قريب إن شاء الله.";

    public const DONE_NO_NAME = "شكرا بزاف 🙏\nتوصلنا بالطلب ديالك، وواحد من الفريق ديالنا غادي يتواصل معاك قريب إن شاء الله.";

    /** Same, outside office hours (evening/night): the call comes in the morning. */
    public const DONE_EVENING = "شكرا %s 🙏\nتوصلنا بالطلب ديالك، وغدا فالصباح غادي يتصل بيك واحد من الفريق ديالنا إن شاء الله.";

    public const DONE_EVENING_NO_NAME = "شكرا بزاف 🙏\nتوصلنا بالطلب ديالك، وغدا فالصباح غادي يتصل بيك واحد من الفريق ديالنا إن شاء الله.";

    public const RETRY = "عافاك ختار من الاختيارات اللي تحت 👇\n\n";

    public const REMINDER = "مازال معانا؟ 😊 جاوب غير على هاد السؤال باش نكملو:\n\n";

    public const LIST_BUTTON = 'ختار من هنا';

    /** The "Reporté" note the commercial sees when the customer went quiet. */
    public const TASK_NOTE = '🤖 الكليان ما كملش مع البوت. عاود تواصل معاه من التيليفون (فابور).';

    /** @var array<string, array{0: string, 1: string}> id => [label, tag] */
    public const INTENTS = [
        'buy' => ['🏠 نشري', 'Achat'],
        'rent' => ['🔑 نكري', 'Location'],
        'sell' => ['💰 نبيع', 'Vente'],
    ];

    /** @var array<string, array{0: string, 1: string}> */
    public const TYPES = [
        'apartment' => ['شقة', 'Appartement'],
        'villa' => ['فيلا', 'Villa'],
        'riad' => ['رياض', 'Riad'],
        'house' => ['دار', 'Maison'],
        'land' => ['أرض', 'Terrain'],
        'commercial' => ['محل / مكتب', 'Local / Bureau'],
    ];

    /** @var array<string, array{0: string, 1: ?string}> */
    public const ZONES = [
        'gueliz' => ['جليز', 'Guéliz'],
        'hivernage' => ['الحي الشتوي', 'Hivernage'],
        'targa' => ['تاركة', 'Targa'],
        'mhamid' => ['المحاميد', 'M’hamid'],
        'route_casa' => ['طريق الدار البيضاء', 'Route de Casa'],
        'ourika' => ['طريق أوريكا', 'Route de l’Ourika'],
        'palmeraie' => ['النخيل', 'Palmeraie'],
        'medina' => ['المدينة القديمة', 'Médina'],
        'tamansourt' => ['تامنصورت', 'Tamansourt'],
        'other' => ['حي آخر ✍️', null],
    ];

    /** @var array<string, array{0: string, 1: string, 2: string}> id => [label, description, tag] */
    public const BUDGETS_BUY = [
        'b1' => ['أقل من 50 مليون', 'أقل من 500.000 درهم', 'Budget < 1 M'],
        'b2' => ['50 – 100 مليون', '500.000 – 1.000.000 درهم', 'Budget < 1 M'],
        'b3' => ['100 – 300 مليون', '1 – 3 مليون درهم', 'Budget 1–3 M'],
        'b4' => ['كثر من 300 مليون', 'كثر من 3 مليون درهم', 'Budget > 3 M'],
    ];

    /** @var array<string, array{0: string, 1: string, 2: string}> */
    public const BUDGETS_RENT = [
        'r1' => ['أقل من 3.000 درهم', 'فالشهر', 'Loyer < 3 000'],
        'r2' => ['3.000 – 6.000 درهم', 'فالشهر', 'Loyer 3 000–6 000'],
        'r3' => ['6.000 – 10.000 درهم', 'فالشهر', 'Loyer 6 000–10 000'],
        'r4' => ['كثر من 10.000 درهم', 'فالشهر', 'Loyer > 10 000'],
    ];

    /** @var array<string, array{0: string, 1: string}> source => [label in the note, tag] */
    public const SOURCES = [
        'meta' => ['إعلان Meta (فيسبوك/إنستا)', 'Meta Ads'],
        'google' => ['إعلان Google', 'Google Ads'],
        'site' => ['الموقع', 'Site'],
        'tiktok' => ['إعلان TikTok', 'TikTok'],
        'direct' => ['مباشر', 'Direct'],
    ];

    /** Words a customer may type instead of tapping, per intent (whole words only). */
    public const INTENT_WORDS = [
        'buy' => ['نشري', 'شري', 'شرا', 'الشرا', 'شراء', 'achat', 'acheter', 'buy'],
        'rent' => ['نكري', 'كرا', 'الكرا', 'كراء', 'location', 'louer', 'rent'],
        'sell' => ['نبيع', 'بيع', 'البيع', 'vendre', 'vente', 'sell'],
    ];

    /** Words that mean "how much?" in free text (whole words). */
    public const PRICE_WORDS = ['ثمن', 'الثمن', 'تمن', 'التمن', 'بشحال', 'شحال', 'السومة', 'سومة', 'prix', 'combien', 'tarif', 'price'];

    /** Words that identify a property type in free text. */
    public const TYPE_WORDS = [
        'apartment' => ['شقة', 'شقه', 'برطمة', 'برطما', 'appartement', 'appart'],
        'villa' => ['فيلا', 'villa'],
        'riad' => ['رياض', 'riad'],
        'house' => ['دار', 'منزل', 'maison'],
        'land' => ['أرض', 'ارض', 'بقعة', 'terrain'],
        'commercial' => ['محل', 'مكتب', 'مكازة', 'local', 'bureau', 'magasin'],
    ];
}
