import { getSettings } from "@/lib/settings";

export const metadata = {
  title: "Politique de confidentialité",
  description: "Comment Khadmatona Group collecte, utilise et protège vos données personnelles, et comment demander leur suppression.",
};

/**
 * Public privacy policy. Also the URL given to Meta (app "Khadmatona Social",
 * instant forms) for the privacy policy and the data deletion instructions.
 */
export default async function PrivacyPage() {
  const settings = await getSettings();
  const email = settings.contact_email;
  const phone = settings.contact_phone;
  const address = settings.address;

  const sections: { id: string; title: string; body: React.ReactNode }[] = [
    {
      id: "responsable",
      title: "1. Responsable du traitement",
      body: (
        <p>
          Les données sont traitées par Khadmatona Group, agence immobilière à Marrakech (vente, location, location saisonnière et gestion de biens)
          {address ? <>, {address}</> : null}. Pour toute question : {email ? <a href={`mailto:${email}`} className="text-gold-primary underline" dir="ltr">{email}</a> : "le formulaire de la page Contact"}
          {phone ? <> ou au <span dir="ltr">{phone}</span></> : null}.
        </p>
      ),
    },
    {
      id: "donnees",
      title: "2. Données collectées",
      body: (
        <ul className="list-disc space-y-1 ps-5">
          <li>Identité et contact : nom, prénom, téléphone, adresse e-mail.</li>
          <li>Votre projet immobilier : service souhaité, type de bien, budget, dates, quartier, messages envoyés.</li>
          <li>Les échanges avec notre équipe : messages WhatsApp, appels, rendez-vous et visites.</li>
          <li>Les informations transmises par Meta (Facebook, Instagram, WhatsApp) lorsque vous remplissez un formulaire publicitaire ou nous écrivez depuis une publicité : les champs du formulaire et la publicité d’origine.</li>
          <li>Données de navigation sur khadmatona.com : pages vues, source de la visite (mesure d’audience).</li>
        </ul>
      ),
    },
    {
      id: "finalites",
      title: "3. Utilisation",
      body: (
        <ul className="list-disc space-y-1 ps-5">
          <li>Vous recontacter et répondre à votre demande (achat, vente, location, gestion, séjour).</li>
          <li>Organiser les visites, préparer les contrats et assurer le suivi client.</li>
          <li>Mesurer l’efficacité de nos publicités, sans revendre vos données.</li>
        </ul>
      ),
    },
    {
      id: "partage",
      title: "4. Destinataires",
      body: (
        <p>
          Vos données sont accessibles uniquement à l’équipe Khadmatona Group chargée de votre demande, et à nos prestataires techniques (hébergement, Meta pour les
          publicités et WhatsApp). Elles ne sont jamais vendues ni louées.
        </p>
      ),
    },
    {
      id: "conservation",
      title: "5. Durée de conservation",
      body: <p>Les données des prospects sont conservées 3 ans après le dernier contact, et celles des clients pendant la durée légale liée aux contrats.</p>,
    },
    {
      id: "droits",
      title: "6. Vos droits",
      body: (
        <p>
          Conformément à la loi marocaine 09-08 sur la protection des données personnelles, vous pouvez accéder à vos données, les rectifier, vous opposer à leur
          traitement ou demander leur suppression. Vous pouvez aussi saisir la CNDP (www.cndp.ma).
        </p>
      ),
    },
    {
      id: "suppression",
      title: "7. Demander la suppression de vos données",
      body: (
        <p>
          Envoyez-nous votre demande {email ? <>par e-mail à <a href={`mailto:${email}`} className="text-gold-primary underline" dir="ltr">{email}</a></> : "depuis la page Contact"}
          {settings.contact_whatsapp ? <> ou par WhatsApp au <span dir="ltr">{settings.contact_whatsapp}</span></> : null}, en indiquant le numéro de téléphone ou l’e-mail
          utilisé. Les données sont supprimées sous 30 jours et une confirmation vous est envoyée.
        </p>
      ),
    },
  ];

  return (
    <div className="mx-auto max-w-3xl px-4 py-12 sm:px-6 sm:py-16 lg:px-8">
      <p className="mb-2 text-[0.72rem] font-bold tracking-[0.16em] text-gold-primary uppercase">Khadmatona Group</p>
      <h1 className="font-display text-3xl font-semibold text-text sm:text-4xl">Politique de confidentialité</h1>
      <p className="mt-3 text-sm text-text-muted">Dernière mise à jour : 11 décembre 2026</p>
      <div className="mt-8 flex flex-col gap-8 text-[0.98rem] leading-relaxed text-text-muted">
        {sections.map((s) => (
          <section key={s.id} id={s.id}>
            <h2 className="font-display text-xl font-semibold text-text">{s.title}</h2>
            <div className="mt-2">{s.body}</div>
          </section>
        ))}
      </div>
    </div>
  );
}
