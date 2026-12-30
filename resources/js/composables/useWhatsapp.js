import { capitalize, parseDate, weekdayName, weekdayShort } from "@/composables/useDates";

/**
 * Free WhatsApp links (api.whatsapp.com/send) and the messages the arrangement sends.
 * Brazilian numbers are stored without the country code; numbers with up to 11 digits get +55.
 */

/** Phone in international digits ("5511988887777"), or null when there is no number. */
export const normalizePhone = (phone) => {
    const digits = String(phone ?? "").replace(/\D/g, "");
    if (!digits) {
        return null;
    }
    return digits.length <= 11 ? `55${digits}` : digits;
};

/** Link that opens WhatsApp with the text; without a phone the user picks the contact. */
export const whatsappUrl = (phone, text) => {
    const params = new URLSearchParams();
    const normalized = normalizePhone(phone);
    if (normalized) {
        params.set("phone", normalized);
    }
    params.set("text", text);
    return `https://api.whatsapp.com/send?${params.toString()}`;
};

export const firstName = (name) => String(name ?? "").trim().split(/\s+/)[0] ?? "";

export const mapsUrl = (address) => `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(address)}`;

const shortDate = (date) => `${String(date.getDate()).padStart(2, "0")}/${String(date.getMonth() + 1).padStart(2, "0")}`;

const greeting = (name) => (firstName(name) ? `Olá, ${firstName(name)}! Tudo bem?` : "Olá! Tudo bem?");

/**
 * Asks one of our speakers to give a talk in the partner congregation. Empty details are left out.
 *
 * @param {{ speakerName: string, date: string, schedule: object, speech: { number: number, theme: string } }} details
 */
export const designationMessage = ({ speakerName, date, schedule, speech, responseUrl = null }) => {
    const day = parseDate(date);
    const contact = [schedule.contact, schedule.phone].filter(Boolean).join(" - ");
    const lines = [
        greeting(speakerName),
        "",
        "Temos uma designação de discurso público para você:",
        "",
        `*Data:* ${day ? `${capitalize(weekdayName(day))}, ${date}` : date}`,
        `*Congregação:* ${schedule.congregation}`,
        schedule.address ? `*Endereço:* ${schedule.address}` : null,
        schedule.address ? mapsUrl(schedule.address) : null,
        schedule.hour ? `*Horário:* ${schedule.hour}` : null,
        contact ? `*Contato:* ${contact}` : null,
        `*Tema:* ${speech.number} - ${speech.theme}`,
        "",
        responseUrl
            ? `Por favor, confirme por este link se poderá fazer o discurso nesse dia: ${responseUrl}`
            : "Por favor, me confirme se poderá fazer o discurso nesse dia.",
    ];
    return lines.filter((line) => line !== null).join("\n");
};

/**
 * The offer to the partner congregation: our speakers with a reply template, and the dates on which we
 * need one of theirs. For those dates we pick the theme ourselves, so we only ask for names and theme lists.
 *
 * @param {{ contactName: ?string, monthText: string, speakerNames: string[], ourDates: string[] }} details
 */
export const offerMessage = ({ contactName, monthText, speakerNames, ourDates }) => {
    const lines = [
        greeting(contactName),
        "",
        `Segue nossa proposta de oradores para ${monthText}:`,
        "",
        ...speakerNames.map((name, index) => `${index + 1}) ${name} – tema nº ___ – data sugerida ___`),
        "",
        "Pode responder copiando este modelo e preenchendo os espaços. Os temas que cada orador nosso preparou estão no arquivo que vou enviar.",
    ];

    const days = ourDates.map(parseDate).filter(Boolean);
    if (days.length) {
        lines.push(
            "",
            days.length === 1 ? "Precisamos de 1 orador para esta data:" : `Precisamos de ${days.length} oradores para estas datas:`,
            ...days.map((day) => `${capitalize(weekdayShort(day))} ${shortDate(day)}`),
            "",
            "Pode mandar o nome de cada um com a lista de temas que ele faz? Nós escolhemos o tema."
        );
    }

    return lines.join("\n");
};

const dayLabel = (date) => {
    const day = parseDate(date);
    return day ? `${capitalize(weekdayShort(day))} ${shortDate(day)}` : String(date ?? "");
};

const speechLabel = (speech) => (speech ? `nº ${speech.number} – ${speech.theme}` : "tema a definir");

/**
 * Tells the partner that one of our speakers declined and who goes instead.
 *
 * @param {{ contactName: ?string, date: string, oldName: string, newName: string, speech: ?object, keepsSpeech: boolean }} details
 */
export const substitutionMessage = ({ contactName, date, oldName, newName, speech, keepsSpeech }) =>
    [
        greeting(contactName),
        "",
        `Uma mudança no arranjo: ${oldName} não poderá ir em ${dayLabel(date)}.`,
        keepsSpeech && speech
            ? `No lugar dele vai ${newName}, com o mesmo tema (${speechLabel(speech)}).`
            : `No lugar dele vai ${newName}. O tema eu te confirmo em seguida.`,
    ].join("\n");

/**
 * The month closed with the partner: who goes, who comes, dates and themes.
 *
 * @param {{
 *   contactName: ?string,
 *   monthText: string,
 *   ours: { date: string, speakerName: ?string, speech: ?object, phone: ?string }[],
 *   theirs: { date: string, speakerName: ?string, speech: ?object }[],
 *   withPhones: boolean,
 * }} details
 */
export const partnerSummaryMessage = ({ contactName, monthText, ours, theirs, withPhones }) => {
    const lines = [greeting(contactName), "", `Segue o resumo do arranjo de ${monthText}:`];
    if (ours.length) {
        lines.push(
            "",
            "*Nossos oradores (vão até vocês):*",
            ...ours.map((row) =>
                [dayLabel(row.date), row.speakerName ?? "orador a definir", speechLabel(row.speech), withPhones ? row.phone : null]
                    .filter(Boolean)
                    .join(" – ")
            )
        );
    }
    if (theirs.length) {
        lines.push(
            "",
            "*Seus oradores (vêm até nós):*",
            ...theirs.map((row) => [dayLabel(row.date), row.speakerName || "orador a definir", speechLabel(row.speech)].join(" – "))
        );
    }
    return lines.join("\n");
};

