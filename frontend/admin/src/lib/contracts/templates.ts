// Contract templates (validated mockup, Dec 2026). Wording FR + AR; the backend
// only knows ids and parties (backend/app/Modules/Contract/Domain/Templates.php).
// Placeholders {key} are replaced by the form values; empty -> dotted line.

export type ContractCategory = "vente" | "location" | "autres";
export type ContractLanguage = "fr" | "ar" | "bi";

export interface ContractParty { slot: "p1" | "p2"; fr: string; ar: string }

export interface ContractTemplate {
  id: string;
  cat: ContractCategory;
  name: string;
  ar: string;
  law: string;
  desc: string;
  kw: string;
  /** Which party a picked property's owner fills ("" = none). */
  owner: "" | "p1" | "p2";
  parties: ContractParty[];
  bien: boolean;
  shortParties?: boolean;
  fields: string[];
  defaults: Record<string, string>;
  note?: string;
  /** [heading FR, text FR, heading AR, text AR] */
  arts: [string, string, string, string][];
}

export const CATEGORY_LABELS: Record<ContractCategory, string> = { vente: "Vente", location: "Location", autres: "Autres" };

export const LABELS: Record<string, string> = {
  nom: 'Nom complet', cin: 'CIN / Passeport', nat: 'Nationalité', adresse: 'Adresse', tel: 'Téléphone',
  bien_type: 'Type de bien', bien_adresse: 'Adresse du bien', bien_surface: 'Surface (m²)', bien_pieces: 'Nombre de pièces', bien_tf: 'Titre foncier n°',
  date_debut: 'Date d’effet', date_fin: 'Date de fin', duree_mois: 'Durée (mois)', loyer: 'Loyer (DH)', charges: 'Charges (DH)', caution: 'Dépôt de garantie (DH)',
  jour_paiement: 'Payable avant le (jour)', meuble: 'Vide ou meublé', usage: 'Usage', periode_loyer: 'Loyer par (mois / nuit)',
  date_visite: 'Date de visite', heure_visite: 'Heure', prix: 'Prix (DH)', commission: 'Honoraires (%)', delai: 'Délai de protection (mois)',
  exclusif: 'Mandat (simple / exclusif)', financement: 'Financement', validite: 'Offre valable jusqu’au', avance: 'Avance prévue (DH)', notaire: 'Notaire désigné', charge_honoraires: 'Honoraires à la charge de',
  type_edl: 'Entrée ou sortie', date_edl: 'Date', compteur_eau: 'Compteur eau (m³)', compteur_elec: 'Compteur électricité (kWh)', nb_cles: 'Nombre de clés', etat_general: 'État général', observations: 'Observations',
  periode: 'Période', date_paiement: 'Date de paiement', mode: 'Mode (espèces, virement, chèque)', date_remise: 'Date de remise', montant: 'Montant (DH)', documents: 'Documents remis',
  bien_capacite: 'Capacité (personnes)', frais_menage: 'Frais de ménage par séjour (DH)', frais_service: 'Frais de mise en service (DH)', prix_plancher: 'Prix minimum par nuit (DH)', seuil_travaux: 'Travaux sans accord jusqu’à (DH)', encaissement: 'Paiements encaissés par', jour_releve: 'Relevé mensuel avant le (jour)', delai_versement: 'Versement sous (jours)', preavis: 'Préavis (jours)', banque: 'Banque', rib: 'RIB (24 chiffres)',
  lieu: 'Fait à', date_acte: 'Date du contrat', agent: 'Commercial(e)'
};


export const WIDE_FIELDS = new Set(["adresse", "bien_adresse", "observations", "documents", "etat_general", "rib"]);
export const DATE_FIELDS = new Set(["date_debut", "date_fin", "date_visite", "validite", "date_edl", "date_paiement", "date_remise", "date_acte"]);
export const NUMBER_FIELDS = new Set(["bien_surface", "bien_pieces", "duree_mois", "delai", "jour_paiement", "nb_cles", "compteur_eau", "compteur_elec", "bien_capacite", "jour_releve", "delai_versement", "preavis"]);
export const SELECT_FIELDS: Record<string, string[]> = {
  meuble: ["vide", "meublé"],
  usage: ["habitation", "professionnel"],
  exclusif: ["simple", "exclusif"],
  type_edl: ["entrée", "sortie"],
  periode_loyer: ["mois", "nuit"],
  mode: ["espèces", "virement", "chèque"],
  financement: ["comptant", "crédit bancaire"],
  charge_honoraires: ["l'acquéreur", "le vendeur"],
  encaissement: ["KHADMATONA GROUP", "le propriétaire"],
};

export const AR_VALUES: Record<string, string> = { 'vide': 'فارغ', 'meublé': 'مفروش', 'habitation': 'السكنى', 'simple': 'بسيطة', 'exclusif': 'حصرية', 'entrée': 'الدخول', 'sortie': 'الخروج', 'mois': 'شهر', 'nuit': 'ليلة', 'espèces': 'نقدا', 'virement': 'تحويل بنكي', 'chèque': 'شيك', 'Appartement': 'شقة', 'Villa': 'فيلا', 'Studio': 'استوديو', 'Riad': 'رياض', '12 mois': '12 شهرا', '6 mois': '6 أشهر', '3 mois': '3 أشهر', 'Marrakech': 'مراكش', 'Marocaine': 'مغربية', 'Française': 'فرنسية', "l'acquéreur": 'المشتري', 'le vendeur': 'البائع', 'comptant': 'نقدا', 'bon': 'جيدة', 'professionnel': 'المهني', 'crédit bancaire': 'قرض بنكي', 'KHADMATONA GROUP': 'مجموعة خدماتنا', 'le propriétaire': 'المالك' };

export const PARTY_FULL = ['nom', 'cin', 'nat', 'adresse', 'tel'];
export const PARTY_SHORT = ['nom', 'cin', 'tel'];
export const LINE_AR: Record<string, string> = { nom: 'الاسم', cin: 'ب.ت.و / جواز', nat: 'الجنسية', adresse: 'العنوان', tel: 'الهاتف' };
export const LINE_FR: Record<string, string> = { nom: 'Nom', cin: 'CIN', nat: 'Nationalité', adresse: 'Adresse', tel: 'Tél.' };

export const TEMPLATES: ContractTemplate[] = [
  { id: 'bail', cat: 'location', name: 'Contrat de bail d’habitation', ar: 'عقد كراء محل معد للسكنى', law: 'Loi 67-12', desc: 'Location longue durée, vide ou meublée. Bailleur, locataire, loyer, caution.', kw: 'location bail louer كراء', owner: 'p1',
    parties: [{ slot: 'p1', fr: 'Le bailleur', ar: 'المكري' }, { slot: 'p2', fr: 'Le locataire', ar: 'المكتري' }], bien: true,
    fields: ['date_debut', 'duree_mois', 'loyer', 'charges', 'caution', 'jour_paiement', 'meuble', 'usage'],
    defaults: { duree_mois: '12', meuble: 'vide', usage: 'habitation', jour_paiement: '5', charges: '0' },
    note: 'Loi 67-12 : contrat écrit avec signatures légalisées, état des lieux annexé, dépôt de garantie limité à 2 mois de loyer.',
    arts: [
      ['Article 1 – Objet.', 'Le bailleur donne en location au locataire, qui accepte, le bien suivant : {bien_type} situé {bien_adresse}, d’une superficie d’environ {bien_surface} m², composé de {bien_pieces} pièce(s), titre foncier n° {bien_tf}. Le bien est loué {meuble}.', 'الفصل 1 – موضوع العقد.', 'يكري المكري للمكتري، الذي يقبل، العقار التالي: {bien_type} الكائن ب {bien_adresse}، مساحته حوالي {bien_surface} م²، يتكون من {bien_pieces} غرفة، رسم عقاري عدد {bien_tf}. العقار مكرى {meuble}.'],
      ['Article 2 – Durée.', 'Le présent bail est consenti pour une durée de {duree_mois} mois, à compter du {date_debut}, renouvelable par tacite reconduction conformément à la loi n° 67-12.', 'الفصل 2 – المدة.', 'أبرم هذا العقد لمدة {duree_mois} شهرا ابتداء من {date_debut}، قابلة للتجديد ضمنيا طبقا للقانون رقم 67.12.'],
      ['Article 3 – Loyer.', 'Le loyer mensuel est fixé à {loyer} DH, plus {charges} DH de charges, payable d’avance au plus tard le {jour_paiement} de chaque mois.', 'الفصل 3 – الوجيبة الكرائية.', 'حددت السومة الكرائية الشهرية في {loyer} درهم، تضاف إليها {charges} درهم كتكاليف، تؤدى مسبقا في أجل أقصاه يوم {jour_paiement} من كل شهر.'],
      ['Article 4 – Dépôt de garantie.', 'Le locataire verse ce jour la somme de {caution} DH à titre de dépôt de garantie. Elle lui sera restituée à sa sortie, après état des lieux, déduction faite des sommes dues.', 'الفصل 4 – الضمانة.', 'يدفع المكتري اليوم مبلغ {caution} درهم كضمانة، ترد له عند الإفراغ بعد معاينة حالة المحل وخصم المبالغ المستحقة.'],
      ['Article 5 – Usage.', 'Le bien est loué à usage exclusif de {usage}. Toute sous-location ou cession est interdite sans accord écrit du bailleur.', 'الفصل 5 – الاستعمال.', 'يكرى العقار لغرض {usage} فقط، ويمنع الكراء من الباطن أو التخلي عنه دون موافقة كتابية من المكري.'],
      ['Article 6 – Obligations.', 'Le locataire paie le loyer aux échéances, use des lieux paisiblement et les entretient. Le bailleur garantit la jouissance paisible du bien et prend en charge les grosses réparations.', 'الفصل 6 – الالتزامات.', 'يلتزم المكتري بأداء الكراء في وقته واستعمال المحل بعناية والمحافظة عليه، ويضمن المكري الانتفاع الهادئ بالمحل ويتحمل الإصلاحات الكبرى.'],
      ['Article 7 – État des lieux.', 'Un état des lieux contradictoire est établi à l’entrée et à la sortie et annexé au présent contrat.', 'الفصل 7 – بيان الحالة.', 'تنجز معاينة حضورية لحالة المحل عند الدخول وعند الخروج وتلحق بهذا العقد.']
    ] },
  { id: 'bail_meuble', cat: 'location', name: 'Bail meublé courte / moyenne durée', ar: 'عقد كراء مفروش', law: 'Code des obligations', desc: 'Location meublée de quelques nuits à quelques mois, avec inventaire.', kw: 'meublé saisonnier courte durée مفروش', owner: 'p1',
    parties: [{ slot: 'p1', fr: 'Le bailleur', ar: 'المكري' }, { slot: 'p2', fr: 'Le locataire', ar: 'المكتري' }], bien: true,
    fields: ['date_debut', 'date_fin', 'loyer', 'periode_loyer', 'caution'], defaults: { periode_loyer: 'mois' },
    arts: [
      ['Article 1 – Objet et durée.', 'Le bailleur loue au locataire le bien meublé {bien_type} situé {bien_adresse}, du {date_debut} au {date_fin}, selon l’inventaire du mobilier annexé.', 'الفصل 1 – الموضوع والمدة.', 'يكري المكري للمكتري العقار المفروش {bien_type} الكائن ب {bien_adresse}، من {date_debut} إلى {date_fin}، حسب جرد الأثاث الملحق.'],
      ['Article 2 – Prix.', 'Le loyer est fixé à {loyer} DH par {periode_loyer}. Un dépôt de garantie de {caution} DH est versé ce jour.', 'الفصل 2 – الثمن.', 'حددت الوجيبة في {loyer} درهم عن كل {periode_loyer}، ودفعت اليوم ضمانة قدرها {caution} درهم.'],
      ['Article 3 – Restitution.', 'Le locataire restitue le bien et le mobilier en bon état à la date de fin ; toute dégradation est déduite de la garantie.', 'الفصل 3 – الإرجاع.', 'يرجع المكتري العقار والأثاث في حالة جيدة عند نهاية المدة، ويخصم كل ضرر من الضمانة.']
    ] },
  { id: 'mandat_loc', cat: 'location', name: 'Mandat de location / gestion', ar: 'وكالة الكراء والتسيير', law: 'Mandat', desc: 'Le propriétaire confie la location ou la gestion de son bien à l’agence.', kw: 'mandat gestion propriétaire وكالة', owner: 'p1',
    parties: [{ slot: 'p1', fr: 'Le mandant (propriétaire)', ar: 'الموكل (المالك)' }], bien: true,
    fields: ['loyer', 'commission', 'duree_mois'], defaults: { commission: '20', duree_mois: '12' },
    arts: [
      ['Article 1 – Mission.', 'Le mandant confie à KHADMATONA GROUP la mise en location et la gestion du bien {bien_type} situé {bien_adresse}, au loyer mensuel de {loyer} DH.', 'الفصل 1 – المهمة.', 'يعهد الموكل لمجموعة خدماتنا بكراء وتسيير العقار {bien_type} الكائن ب {bien_adresse} بسومة شهرية قدرها {loyer} درهم.'],
      ['Article 2 – Rémunération.', 'L’agence perçoit une commission de {commission} % des loyers encaissés.', 'الفصل 2 – الأجرة.', 'تتقاضى الوكالة عمولة قدرها {commission}٪ من الأكرية المحصلة.'],
      ['Article 3 – Durée.', 'Le mandat est consenti pour {duree_mois} mois, renouvelable par tacite reconduction, et résiliable avec un préavis d’un mois.', 'الفصل 3 – المدة.', 'تمنح هذه الوكالة لمدة {duree_mois} شهرا قابلة للتجديد ضمنيا، ويمكن فسخها بإشعار مسبق لمدة شهر.']
    ] },
  { id: 'conciergerie', cat: 'location', name: 'Contrat de conciergerie (location courte durée)', ar: 'عقد الكونسيرجري (الكراء قصير المدة)', law: 'Mandat – DOC art. 879 et s.', desc: 'Le propriétaire confie son appartement à Khadmatona pour la location courte durée (Airbnb, Booking) : annonces, voyageurs, ménage, commission.', kw: 'conciergerie airbnb booking gestion courte durée saisonnier كونسيرجري تسيير', owner: 'p1',
    parties: [{ slot: 'p1', fr: 'Le propriétaire', ar: 'المالك' }], bien: true,
    fields: ['bien_capacite', 'nb_cles', 'date_visite', 'date_debut', 'duree_mois', 'preavis', 'commission', 'frais_menage', 'frais_service', 'prix_plancher', 'seuil_travaux', 'encaissement', 'jour_releve', 'delai_versement', 'banque', 'rib'], defaults: {},
    note: 'Faire signer l’inventaire avec photos (état des lieux) en annexe, et joindre la CIN du propriétaire, le titre de propriété et l’attestation d’assurance.',
    arts: [
      ['Article 1 – Objet.', 'Le propriétaire confie à KHADMATONA GROUP, qui l’accepte, un mandat de gestion locative de courte durée et de conciergerie du bien désigné ci-dessous. KHADMATONA GROUP agit au nom et pour le compte du propriétaire, dans les limites du présent contrat. Les parties ont visité ensemble le bien le {date_visite}.', 'الفصل 1 – الموضوع.', 'يعهد المالك إلى مجموعة خدماتنا، التي تقبل، بوكالة لتسيير الكراء قصير المدة وخدمات الكونسيرجري للعقار المبين أسفله. تتصرف مجموعة خدماتنا باسم المالك ولحسابه في حدود هذا العقد. وقد زار الطرفان العقار معا بتاريخ {date_visite}.'],
      ['Article 2 – Le bien.', '{bien_type} situé {bien_adresse}, titre foncier n° {bien_tf}, d’une superficie d’environ {bien_surface} m², composé de {bien_pieces} pièce(s), d’une capacité maximale de {bien_capacite} personnes. Le bien est loué meublé et équipé selon l’inventaire avec photos annexé, signé par les deux parties. Nombre de clés remises : {nb_cles}. Le propriétaire déclare avoir le droit de louer le bien et que le règlement de copropriété ne s’y oppose pas.', 'الفصل 2 – العقار.', '{bien_type} الكائن ب {bien_adresse}، رسم عقاري عدد {bien_tf}، مساحته حوالي {bien_surface} م²، يتكون من {bien_pieces} غرفة، طاقته القصوى {bien_capacite} أشخاص. يكرى العقار مفروشا ومجهزا حسب الجرد المصور الملحق والموقع من الطرفين. عدد المفاتيح المسلمة: {nb_cles}. يصرح المالك بأن له الحق في كراء العقار وأن نظام الملكية المشتركة لا يمنع ذلك.'],
      ['Article 3 – Services de KHADMATONA GROUP.', 'Création et optimisation des annonces (Airbnb, Booking.com et autres plateformes) ; fixation des prix selon la saison sans descendre sous {prix_plancher} DH par nuit ; gestion du calendrier, des réservations et de la communication avec les voyageurs ; accueil, remise des clés et départ ; déclaration des voyageurs aux autorités (fiches de police) ; ménage et linge entre chaque séjour ; produits d’accueil ; contrôle du bien après chaque départ ; coordination des petites réparations ; gestion des avis et des litiges avec les plateformes. Toute dépense de travaux au-delà de {seuil_travaux} DH demande l’accord préalable du propriétaire, sauf urgence.', 'الفصل 3 – خدمات مجموعة خدماتنا.', 'إنشاء الإعلانات وتحسينها (Airbnb وBooking.com وغيرها)؛ تحديد الأثمنة حسب الموسم دون النزول عن {prix_plancher} درهم لليلة؛ تسيير الرزنامة والحجوزات والتواصل مع المسافرين؛ الاستقبال وتسليم المفاتيح والمغادرة؛ التصريح بالمسافرين لدى السلطات؛ التنظيف والأفرشة بين كل إقامة؛ مواد الاستقبال؛ مراقبة العقار بعد كل مغادرة؛ تنسيق الإصلاحات الصغيرة؛ تدبير التقييمات والنزاعات مع المنصات. كل مصاريف إصلاح تفوق {seuil_travaux} درهم تتطلب موافقة المالك المسبقة، إلا في حالة الاستعجال.'],
      ['Article 4 – Obligations du propriétaire.', 'Remettre un bien propre, en bon état et équipé ; souscrire une assurance habitation couvrant la location courte durée ; payer l’eau, l’électricité, internet, les charges de copropriété et les taxes du bien ; prendre en charge les grosses réparations et le remplacement des équipements usés ; réserver à l’avance via KHADMATONA GROUP les dates où il occupe le bien, sans annuler les réservations confirmées ; ne pas louer le bien directement ni le confier à un autre gestionnaire pendant le contrat ; déclarer lui-même ses revenus locatifs.', 'الفصل 4 – التزامات المالك.', 'تسليم عقار نظيف وفي حالة جيدة ومجهز؛ إبرام تأمين للسكن يغطي الكراء قصير المدة؛ أداء الماء والكهرباء والإنترنت وتكاليف الملكية المشتركة وضرائب العقار؛ تحمل الإصلاحات الكبرى وتعويض التجهيزات المستهلكة؛ حجز التواريخ التي يشغل فيها العقار مسبقا عبر مجموعة خدماتنا دون إلغاء الحجوزات المؤكدة؛ عدم كراء العقار مباشرة أو تسليمه لمسير آخر طيلة مدة العقد؛ التصريح بمداخيله الكرائية بنفسه.'],
      ['Article 5 – Rémunération.', 'KHADMATONA GROUP perçoit une commission de {commission} % du montant des réservations encaissées, après déduction des frais des plateformes. Frais de ménage : {frais_menage} DH par séjour, payés par le voyageur. Frais de mise en service (photos, annonce, kit d’accueil) : {frais_service} DH, payables une seule fois à la signature. TVA en sus si elle est due.', 'الفصل 5 – الأجرة.', 'تتقاضى مجموعة خدماتنا عمولة قدرها {commission}٪ من مبلغ الحجوزات المحصلة بعد خصم عمولة المنصات. مصاريف التنظيف: {frais_menage} درهم عن كل إقامة يؤديها المسافر. مصاريف الانطلاق (صور، إعلان، أدوات الاستقبال): {frais_service} درهم تؤدى مرة واحدة عند التوقيع. تضاف الضريبة على القيمة المضافة إن كانت مستحقة.'],
      ['Article 6 – Encaissements et versements.', 'Les paiements des voyageurs sont encaissés par {encaissement}. KHADMATONA GROUP envoie au propriétaire, avant le {jour_releve} de chaque mois, un relevé du mois précédent (réservations, montants, commission, ménage, dépenses avec justificatifs). Le solde est réglé dans un délai de {delai_versement} jours après le relevé, par virement : banque {banque}, RIB {rib}.', 'الفصل 6 – التحصيل والأداء.', 'تحصل مبالغ المسافرين من طرف {encaissement}. ترسل مجموعة خدماتنا للمالك قبل يوم {jour_releve} من كل شهر كشفا عن الشهر السابق (الحجوزات، المبالغ، العمولة، التنظيف، المصاريف مع المبررات). يؤدى الرصيد داخل أجل {delai_versement} يوما بعد الكشف، بتحويل بنكي: البنك {banque}، رقم الحساب {rib}.'],
      ['Article 7 – Dégâts et responsabilité.', 'KHADMATONA GROUP contrôle le bien après chaque séjour et réclame au voyageur et à la plateforme la réparation des dégâts ; les sommes obtenues sont reversées au propriétaire. KHADMATONA GROUP a une obligation de moyens : elle ne garantit ni taux d’occupation ni revenu, et ne répond des dégâts, vols ou de l’usure normale qu’en cas de faute prouvée de sa part.', 'الفصل 7 – الأضرار والمسؤولية.', 'تراقب مجموعة خدماتنا العقار بعد كل إقامة وتطالب المسافر والمنصة بإصلاح الأضرار، وترد المبالغ المحصلة للمالك. التزام مجموعة خدماتنا التزام ببذل عناية: لا تضمن نسبة إشغال ولا مدخولا، ولا تسأل عن الأضرار أو السرقة أو الاستهلاك العادي إلا في حالة خطأ ثابت من جانبها.'],
      ['Article 8 – Durée et résiliation.', 'Le contrat est conclu pour {duree_mois} mois à compter du {date_debut}, renouvelable par tacite reconduction. Chaque partie peut y mettre fin par écrit avec un préavis de {preavis} jours. Les réservations confirmées avant la résiliation sont honorées et donnent lieu à la commission. À la fin du contrat, KHADMATONA GROUP restitue les clés et un relevé de clôture dans les 15 jours.', 'الفصل 8 – المدة والفسخ.', 'أبرم هذا العقد لمدة {duree_mois} شهرا ابتداء من {date_debut}، قابلة للتجديد ضمنيا. يمكن لكل طرف إنهاؤه كتابة بإشعار مسبق مدته {preavis} يوما. تحترم الحجوزات المؤكدة قبل الفسخ وتستحق عنها العمولة. عند نهاية العقد ترد مجموعة خدماتنا المفاتيح وكشف الحساب النهائي داخل 15 يوما.'],
      ['Article 9 – Données et litiges.', 'Les données des voyageurs et du propriétaire sont traitées uniquement pour ce contrat, conformément à la loi 09-08. Le contrat est soumis au droit marocain ; à défaut d’accord amiable sous 30 jours, les tribunaux de Marrakech sont compétents.', 'الفصل 9 – المعطيات والنزاعات.', 'تعالج معطيات المسافرين والمالك لغرض هذا العقد فقط طبقا للقانون 09.08. يخضع العقد للقانون المغربي، وفي حالة عدم الاتفاق الودي داخل 30 يوما تختص محاكم مراكش.']
    ] },
  { id: 'edl', cat: 'location', name: 'État des lieux (entrée / sortie)', ar: 'بيان حالة المحل', law: 'Annexe au bail', desc: 'Compteurs, clés, état de chaque pièce, signé par les deux parties.', kw: 'etat des lieux entrée sortie معاينة', owner: 'p1',
    parties: [{ slot: 'p1', fr: 'Le bailleur', ar: 'المكري' }, { slot: 'p2', fr: 'Le locataire', ar: 'المكتري' }], bien: true, shortParties: true,
    fields: ['type_edl', 'date_edl', 'compteur_eau', 'compteur_elec', 'nb_cles', 'etat_general', 'observations'], defaults: { type_edl: 'entrée', etat_general: 'bon' },
    arts: [
      ['', 'État des lieux d’{type_edl} établi le {date_edl} pour le bien {bien_type} situé {bien_adresse}, en présence du bailleur et du locataire.', '', 'بيان حالة {type_edl} أنجز بتاريخ {date_edl} للعقار {bien_type} الكائن ب {bien_adresse} بحضور المكري والمكتري.'],
      ['Compteurs et clés :', 'eau {compteur_eau} m³, électricité {compteur_elec} kWh. Clés remises : {nb_cles}.', 'العدادات والمفاتيح:', 'الماء {compteur_eau} م³، الكهرباء {compteur_elec} كيلوواط. المفاتيح المسلمة: {nb_cles}.'],
      ['État général :', '{etat_general}. Observations pièce par pièce : {observations}.', 'الحالة العامة:', '{etat_general}. ملاحظات حسب كل غرفة: {observations}.']
    ] },
  { id: 'quittance', cat: 'location', name: 'Quittance de loyer', ar: 'مخالصة كراء', law: 'Reçu', desc: 'Reçu mensuel remis au locataire après paiement.', kw: 'quittance reçu loyer مخالصة توصيل', owner: 'p1',
    parties: [{ slot: 'p1', fr: 'Le bailleur', ar: 'المكري' }, { slot: 'p2', fr: 'Le locataire', ar: 'المكتري' }], bien: true, shortParties: true,
    fields: ['periode', 'loyer', 'charges', 'date_paiement', 'mode'], defaults: { mode: 'espèces', charges: '0' },
    arts: [
      ['', 'Je soussigné(e) {p1_nom}, bailleur, reconnais avoir reçu de {p2_nom} la somme de {loyer} DH au titre du loyer et {charges} DH de charges pour la période de {periode}, pour le bien situé {bien_adresse}.', '', 'أنا الموقع(ة) أسفله {p1_nom}، المكري، أقر بأنني توصلت من {p2_nom} بمبلغ {loyer} درهم عن الكراء و{charges} درهم عن التكاليف عن فترة {periode}، للعقار الكائن ب {bien_adresse}.'],
      ['', 'Paiement reçu le {date_paiement} par {mode}.', '', 'تم الأداء بتاريخ {date_paiement} {mode}.']
    ] },
  { id: 'caution_recu', cat: 'location', name: 'Reçu de dépôt de garantie', ar: 'توصيل الضمانة', law: 'Reçu', desc: 'Preuve du versement de la caution à l’entrée.', kw: 'caution garantie reçu ضمانة', owner: 'p1',
    parties: [{ slot: 'p1', fr: 'Le bailleur', ar: 'المكري' }, { slot: 'p2', fr: 'Le locataire', ar: 'المكتري' }], bien: true, shortParties: true,
    fields: ['caution', 'date_paiement', 'mode'], defaults: { mode: 'espèces' },
    arts: [
      ['', 'Le bailleur {p1_nom} reconnaît avoir reçu de {p2_nom} la somme de {caution} DH à titre de dépôt de garantie pour le bien situé {bien_adresse}, le {date_paiement}, par {mode}.', '', 'يقر المكري {p1_nom} بأنه توصل من {p2_nom} بمبلغ {caution} درهم كضمانة عن العقار الكائن ب {bien_adresse}، بتاريخ {date_paiement}، {mode}.'],
      ['', 'Cette somme sera restituée au locataire à sa sortie, après état des lieux et déduction des sommes éventuellement dues.', '', 'يرد هذا المبلغ للمكتري عند الإفراغ بعد معاينة حالة المحل وخصم المبالغ المستحقة إن وجدت.']
    ] },
  { id: 'cles', cat: 'location', name: 'Attestation de remise des clés', ar: 'شهادة تسليم المفاتيح', law: 'Attestation', desc: 'Remise des clés au locataire, à l’acheteur ou au propriétaire.', kw: 'clés cles remise مفاتيح', owner: 'p1',
    parties: [{ slot: 'p1', fr: 'Remis par', ar: 'المسلم' }, { slot: 'p2', fr: 'Reçu par', ar: 'المستلم' }], bien: true, shortParties: true,
    fields: ['date_remise', 'nb_cles'], defaults: {},
    arts: [
      ['', '{p1_nom} remet ce jour, {date_remise}, à {p2_nom} {nb_cles} clé(s) du bien {bien_type} situé {bien_adresse}.', '', 'سلم {p1_nom} اليوم {date_remise} إلى {p2_nom} عدد {nb_cles} من مفاتيح العقار {bien_type} الكائن ب {bien_adresse}.'],
      ['', 'Le destinataire reconnaît les avoir reçues et en devient responsable.', '', 'يقر المستلم بتوصله بها ويصبح مسؤولا عنها.']
    ] },
  { id: 'bon_visite', cat: 'vente', name: 'Bon de visite', ar: 'سند الزيارة', law: 'Protège la commission', desc: 'Le client signe qu’il a visité le bien avec l’agence. Vente ou location.', kw: 'bon de visite visite زيارة', owner: '',
    parties: [{ slot: 'p1', fr: 'Le visiteur', ar: 'الزائر' }], bien: true, shortParties: true,
    fields: ['date_visite', 'heure_visite', 'prix', 'commission', 'delai'], defaults: { commission: '2,5', delai: '12' },
    arts: [
      ['', 'Je soussigné(e) {p1_nom}, titulaire de la CIN n° {p1_cin}, reconnais avoir visité le {date_visite} à {heure_visite}, par l’intermédiaire de KHADMATONA GROUP représentée par {agent}, le bien suivant : {bien_type} situé {bien_adresse}, proposé au prix de {prix} DH.', '', 'أنا الموقع(ة) أسفله {p1_nom}، الحامل(ة) للبطاقة الوطنية رقم {p1_cin}، أقر بأنني زرت بتاريخ {date_visite} على الساعة {heure_visite}، بواسطة مجموعة خدماتنا في شخص {agent}، العقار التالي: {bien_type} الكائن ب {bien_adresse}، المعروض بثمن {prix} درهم.'],
      ['', 'Je reconnais que ce bien m’a été présenté pour la première fois par KHADMATONA GROUP.', '', 'أقر بأن هذا العقار عرض علي لأول مرة من طرف مجموعة خدماتنا.'],
      ['', 'Je m’engage, en cas d’achat ou de location de ce bien, directement ou par personne interposée, dans un délai de {delai} mois, à passer par KHADMATONA GROUP et à lui régler des honoraires de {commission} % du prix.', '', 'ألتزم، في حالة شراء أو كراء هذا العقار مباشرة أو بواسطة الغير خلال أجل {delai} شهرا، أن يتم ذلك عن طريق مجموعة خدماتنا وأن أؤدي لها أتعابا قدرها {commission}٪ من الثمن.']
    ] },
  { id: 'mandat_vente', cat: 'vente', name: 'Mandat de vente (simple / exclusif)', ar: 'وكالة البيع', law: 'Mandat', desc: 'Le propriétaire charge l’agence de vendre son bien : prix, honoraires, durée.', kw: 'mandat vente vendre بيع وكالة', owner: 'p1',
    parties: [{ slot: 'p1', fr: 'Le mandant (propriétaire)', ar: 'الموكل (المالك)' }], bien: true,
    fields: ['exclusif', 'prix', 'commission', 'duree_mois'], defaults: { exclusif: 'exclusif', commission: '2,5', duree_mois: '3' },
    arts: [
      ['Article 1 – Objet.', 'Le mandant, propriétaire du bien {bien_type} situé {bien_adresse} (titre foncier n° {bien_tf}, {bien_surface} m²), donne un mandat {exclusif} à KHADMATONA GROUP pour rechercher un acquéreur.', 'الفصل 1 – الموضوع.', 'يمنح الموكل، مالك العقار {bien_type} الكائن ب {bien_adresse} (رسم عقاري عدد {bien_tf}، {bien_surface} م²)، لمجموعة خدماتنا وكالة {exclusif} للبحث عن مشتر.'],
      ['Article 2 – Prix.', 'Le prix demandé est de {prix} DH net vendeur, modifiable avec l’accord écrit du mandant.', 'الفصل 2 – الثمن.', 'حدد الثمن المطلوب في {prix} درهم صافية للبائع، ولا يعدل إلا بموافقة كتابية من الموكل.'],
      ['Article 3 – Honoraires.', 'En cas de vente avec un acquéreur présenté par l’agence, le mandant verse des honoraires de {commission} % du prix, exigibles à la signature de l’acte définitif.', 'الفصل 3 – الأتعاب.', 'في حالة البيع لمشتر قدمته الوكالة، يؤدي الموكل أتعابا قدرها {commission}٪ من الثمن، تستحق عند توقيع العقد النهائي.'],
      ['Article 4 – Durée.', 'Le mandat est consenti pour {duree_mois} mois à compter de sa signature. En mandat exclusif, le mandant s’interdit de vendre directement ou par un autre intermédiaire pendant cette durée.', 'الفصل 4 – المدة.', 'تمنح هذه الوكالة لمدة {duree_mois} شهرا ابتداء من توقيعها. وفي الوكالة الحصرية يمتنع الموكل عن البيع مباشرة أو عبر وسيط آخر خلال هذه المدة.'],
      ['Article 5 – Engagements de l’agence.', 'Publier le bien, organiser les visites avec bon de visite signé, et informer le mandant de toute offre reçue.', 'الفصل 5 – التزامات الوكالة.', 'نشر العقار، وتنظيم الزيارات بسند زيارة موقع، وإخبار الموكل بكل عرض.']
    ] },
  { id: 'offre_achat', cat: 'vente', name: 'Offre d’achat', ar: 'عرض الشراء', law: 'Avant notaire', desc: 'L’acheteur propose un prix au vendeur, avec une date limite.', kw: 'offre achat acheter شراء عرض', owner: 'p2',
    parties: [{ slot: 'p1', fr: 'L’acheteur', ar: 'المشتري' }, { slot: 'p2', fr: 'Le vendeur', ar: 'البائع' }], bien: true,
    fields: ['prix', 'financement', 'validite'], defaults: { financement: 'comptant' },
    note: 'Loi 41-25 : l’offre n’est ni une vente ni un compromis. Si elle est acceptée, la vente se fait chez le notaire par acte authentique.',
    arts: [
      ['', 'Je soussigné(e) {p1_nom} (CIN {p1_cin}) propose d’acquérir le bien {bien_type} situé {bien_adresse}, titre foncier n° {bien_tf}, appartenant à {p2_nom}, au prix de {prix} DH.', '', 'أنا الموقع(ة) أسفله {p1_nom} (ب.ت.و {p1_cin}) أقترح شراء العقار {bien_type} الكائن ب {bien_adresse}، رسم عقاري عدد {bien_tf}، في ملك {p2_nom}، بثمن {prix} درهم.'],
      ['', 'Financement : {financement}. Cette offre est valable jusqu’au {validite}.', '', 'التمويل: {financement}. هذا العرض صالح إلى غاية {validite}.'],
      ['', 'Si l’offre est acceptée, la vente sera conclue par acte authentique chez le notaire choisi par les parties.', '', 'في حالة قبول العرض، يبرم البيع بعقد رسمي لدى الموثق الذي يختاره الطرفان.']
    ] },
  { id: 'fiche_notaire', cat: 'vente', name: 'Fiche de transmission au notaire', ar: 'بطاقة الإحالة على الموثق', law: 'Remplace le « contrat de vente »', desc: 'Toutes les infos vendeur, acheteur, bien et prix, prêtes pour le notaire.', kw: 'vente notaire compromis contrat de vente بيع موثق', owner: 'p1',
    parties: [{ slot: 'p1', fr: 'Le vendeur', ar: 'البائع' }, { slot: 'p2', fr: 'L’acquéreur', ar: 'المشتري' }], bien: true,
    fields: ['prix', 'avance', 'notaire', 'commission', 'charge_honoraires'], defaults: { commission: '2,5', charge_honoraires: "l'acquéreur" },
    note: 'Depuis la loi 41-25, la vente et la promesse de vente se font par acte authentique. Cette fiche prépare le dossier du notaire, elle ne vaut pas vente.',
    arts: [
      ['Bien :', '{bien_type}, {bien_adresse}, titre foncier n° {bien_tf}, {bien_surface} m².', 'العقار:', '{bien_type}، {bien_adresse}، رسم عقاري عدد {bien_tf}، {bien_surface} م².'],
      ['Prix convenu :', '{prix} DH. Avance prévue : {avance} DH, à verser chez le notaire.', 'الثمن المتفق عليه:', '{prix} درهم. التسبيق المتوقع: {avance} درهم يودع لدى الموثق.'],
      ['Notaire désigné :', '{notaire}. Honoraires de l’agence : {commission} %, à la charge de {charge_honoraires}.', 'الموثق المعين:', '{notaire}. أتعاب الوكالة: {commission}٪ على عاتق {charge_honoraires}.'],
      ['', 'Document d’information remis au notaire pour préparer l’acte authentique. Il ne vaut ni vente ni promesse de vente.', '', 'وثيقة إخبارية تسلم للموثق لتحضير العقد الرسمي، ولا تعتبر بيعا ولا وعدا بالبيع.']
    ] },
  { id: 'honoraires', cat: 'vente', name: 'Reconnaissance d’honoraires', ar: 'إقرار بالأتعاب', law: 'Commission', desc: 'Le client reconnaît la commission due à l’agence.', kw: 'honoraires commission أتعاب عمولة', owner: '',
    parties: [{ slot: 'p1', fr: 'Le client', ar: 'الزبون' }], bien: true, shortParties: true,
    fields: ['prix', 'commission', 'montant', 'date_paiement', 'mode'], defaults: { commission: '2,5', mode: 'virement' },
    arts: [
      ['', '{p1_nom} reconnaît devoir à KHADMATONA GROUP des honoraires de {montant} DH ({commission} % du prix de {prix} DH) pour l’opération portant sur le bien {bien_type} situé {bien_adresse}.', '', 'يقر {p1_nom} بأنه مدين لمجموعة خدماتنا بأتعاب قدرها {montant} درهم ({commission}٪ من ثمن {prix} درهم) عن العملية المتعلقة بالعقار {bien_type} الكائن ب {bien_adresse}.'],
      ['', 'Ces honoraires sont payables le {date_paiement}, par {mode}.', '', 'تؤدى هذه الأتعاب بتاريخ {date_paiement}، {mode}.']
    ] },
  { id: 'decharge', cat: 'autres', name: 'Décharge de remise de documents', ar: 'إبراء تسليم وثائق', law: 'Décharge', desc: 'Le client remet ses documents (titre, CIN, plans) à l’agence.', kw: 'décharge documents وثائق', owner: '',
    parties: [{ slot: 'p1', fr: 'Le client', ar: 'الزبون' }], bien: false, shortParties: true,
    fields: ['documents'], defaults: {},
    arts: [
      ['', 'Je soussigné(e) {p1_nom} (CIN {p1_cin}) reconnais avoir remis à KHADMATONA GROUP les documents suivants : {documents}, en date du {date_acte}.', '', 'أنا الموقع(ة) أسفله {p1_nom} (ب.ت.و {p1_cin}) أقر بأنني سلمت لمجموعة خدماتنا الوثائق التالية: {documents}، بتاريخ {date_acte}.'],
      ['', 'L’agence s’engage à les conserver et à les restituer sur simple demande.', '', 'تلتزم الوكالة بالحفاظ عليها وإرجاعها عند أول طلب.']
    ] }
];
