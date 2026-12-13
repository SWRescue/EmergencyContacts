<?php
declare(strict_types=1);

/*
 * Vorlagen für Impressum und Datenschutzerklärung (Schweizer DSG, mit Hinweis zur DSGVO).
 * Bekannte Werte (Vereinsname, Kontakt, Website, Aufbewahrung) werden eingesetzt,
 * alles andere steht als [Platzhalter] in eckigen Klammern und muss ergänzt werden.
 * Die Texte beschreiben, was diese Anwendung tatsächlich speichert; sie ersetzen keine Rechtsberatung.
 */

/** Findet noch nicht ausgefüllte [Platzhalter]. */
function legal_placeholders(string $text): array
{
    preg_match_all('/\[[^\[\]\n]{2,100}\]/u', $text, $m);
    return array_values(array_unique($m[0]));
}

/** Werte aus den Vereinseinstellungen, fehlende als Platzhalter in der jeweiligen Sprache. */
function legal_template_vars(string $lang): array
{
    $ph = [
        'de' => ['email' => '[Kontakt-E-Mail]', 'website' => '[Website]', 'url' => '[Adresse dieser Anwendung]'],
        'en' => ['email' => '[contact email]', 'website' => '[website]', 'url' => '[address of this application]'],
        'fr' => ['email' => '[e-mail de contact]', 'website' => '[site web]', 'url' => '[adresse de cette application]'],
        'it' => ['email' => '[e-mail di contatto]', 'website' => '[sito web]', 'url' => '[indirizzo di questa applicazione]'],
    ][$lang] ?? [];
    $email = trim((string)setting('contact_email'));
    $website = trim((string)setting('website'));
    $url = trim((string)setting('base_url'));
    return [
        '{club}' => club_name(),
        '{email}' => $email !== '' ? $email : $ph['email'],
        '{website}' => $website !== '' ? $website : $ph['website'],
        '{url}' => $url !== '' ? $url : $ph['url'],
        '{days}' => (string)(int)setting('default_retention_days'),
    ];
}

function imprint_template(string $lang): string
{
    $t = LEGAL_IMPRINT[$lang] ?? LEGAL_IMPRINT['de'];
    return strtr($t, legal_template_vars($lang));
}

function privacy_template(string $lang): string
{
    $t = LEGAL_PRIVACY[$lang] ?? LEGAL_PRIVACY['de'];
    return strtr($t, legal_template_vars($lang));
}

const LEGAL_IMPRINT = [
'de' => <<<'TXT'
{club}
[Strasse und Hausnummer]
[PLZ und Ort]
Schweiz

E-Mail: {email}
Telefon: [Telefonnummer, optional]
Website: {website}

Vertretungsberechtigte Person(en): [Vorname Name, Funktion (z. B. Präsident:in)]
Verantwortlich für den Inhalt: [Vorname Name, Funktion]

Rechtsform: Verein nach Art. 60 ff. ZGB
Handelsregister: [Eintrag und UID-Nummer, z. B. CHE-123.456.789 – oder: nicht im Handelsregister eingetragen]

Haftung
Der Verein prüft die Inhalte dieser Website sorgfältig, übernimmt aber keine Gewähr für ihre Richtigkeit, Vollständigkeit und Aktualität. Für Inhalte verlinkter Websites sind ausschliesslich deren Betreiber verantwortlich.

Urheberrecht
Texte, Bilder und Logos dieser Website gehören dem Verein oder den genannten Rechteinhabern. Jede Verwendung ausserhalb dieser Website braucht deren vorherige Zustimmung.
TXT,
'en' => <<<'TXT'
{club}
[street and number]
[postcode and town]
Switzerland

Email: {email}
Phone: [phone number, optional]
Website: {website}

Authorised representative(s): [first name last name, role (e.g. president)]
Responsible for content: [first name last name, role]

Legal form: association under Art. 60 et seq. of the Swiss Civil Code
Commercial register: [entry and UID number, e.g. CHE-123.456.789 – or: not entered in the commercial register]

Liability
The association checks the content of this website carefully but accepts no liability for its accuracy, completeness or timeliness. The operators of linked websites are solely responsible for their content.

Copyright
Texts, images and logos on this website belong to the association or the named rights holders. Any use outside this website requires their prior consent.
TXT,
'fr' => <<<'TXT'
{club}
[rue et numéro]
[NPA et localité]
Suisse

E-mail : {email}
Téléphone : [numéro de téléphone, facultatif]
Site web : {website}

Personne(s) habilitée(s) à représenter l’association : [prénom nom, fonction (p. ex. président·e)]
Responsable du contenu : [prénom nom, fonction]

Forme juridique : association au sens des art. 60 ss CC
Registre du commerce : [inscription et numéro IDE, p. ex. CHE-123.456.789 – ou : non inscrite au registre du commerce]

Responsabilité
L’association vérifie soigneusement le contenu de ce site, mais ne garantit ni son exactitude, ni son exhaustivité, ni son actualité. Les exploitants des sites liés sont seuls responsables de leur contenu.

Droits d’auteur
Les textes, images et logos de ce site appartiennent à l’association ou aux ayants droit mentionnés. Toute utilisation en dehors de ce site requiert leur accord préalable.
TXT,
'it' => <<<'TXT'
{club}
[via e numero civico]
[NPA e località]
Svizzera

E-mail: {email}
Telefono: [numero di telefono, facoltativo]
Sito web: {website}

Persona/e con diritto di rappresentanza: [nome cognome, funzione (p. es. presidente)]
Responsabile dei contenuti: [nome cognome, funzione]

Forma giuridica: associazione ai sensi degli art. 60 segg. CC
Registro di commercio: [iscrizione e numero IDI, p. es. CHE-123.456.789 – oppure: non iscritta nel registro di commercio]

Responsabilità
L’associazione verifica con cura i contenuti di questo sito, ma non ne garantisce l’esattezza, la completezza e l’attualità. I gestori dei siti collegati sono gli unici responsabili dei loro contenuti.

Diritto d’autore
Testi, immagini e loghi di questo sito appartengono all’associazione o ai titolari dei diritti indicati. Ogni utilizzo al di fuori di questo sito richiede il loro consenso preventivo.
TXT,
];

const LEGAL_PRIVACY = [
'de' => <<<'TXT'
Datenschutzerklärung
Stand: [Datum]

1. Verantwortlich
Verantwortlich für die Bearbeitung deiner Personendaten in dieser Anwendung ({url}) ist:
{club}, [Strasse und Hausnummer], [PLZ und Ort], Schweiz
E-Mail: {email}
Ansprechperson für den Datenschutz: [Vorname Name, Funktion]

2. Zweck
Mit dieser Anwendung erfassen Teilnehmende von Anlässen des Vereins ihre Notfallangaben. Wir bearbeiten diese Daten ausschliesslich, damit das Organisationsteam in einem Notfall Angehörige informieren und Rettungskräfte mit wichtigen Informationen unterstützen kann, sowie für die Verwaltung der Konten und Anlässe. Eine Verwendung für andere Zwecke (z. B. Werbung, Mitgliederverwaltung) findet nicht statt.

3. Welche Daten wir bearbeiten
- Konto (freiwillig): Name, E-Mail-Adresse, Sprache, Passwort (nur als sicherer Hashwert gespeichert), Rolle.
- Anmeldung zu einem Anlass: Vorname, Name, Geburtsdatum, Telefon, Adresse, Notfallkontakte (Name, Beziehung, Telefon), E-Mail-Adressen für Zugriffsbenachrichtigungen.
- Gesundheitsangaben (freiwillig): Blutgruppe, Krankenkasse, Allergien, Medikamente, Vorerkrankungen, Hausärztin/Hausarzt und weitere Hinweise. Gesundheitsdaten sind besonders schützenswerte Personendaten.
- Protokolle: wer wann aus welchem Grund auf eine Anmeldung zugegriffen hat; Aktionen von Administrator:innen (z. B. Passwort zurückgesetzt, Datenauskunft erstellt); technische Ereignisse ohne Inhalte deiner Angaben.
- Server-Protokolle des Hostings: IP-Adresse, Zeitpunkt und aufgerufene Seite. [Aufbewahrungsdauer der Server-Protokolle, z. B. 30 Tage]

4. Rechtsgrundlage und Einwilligung
Du gibst deine Angaben freiwillig an. Mit dem Absenden der Anmeldung willigst du ausdrücklich ein, dass wir die Angaben – auch die Gesundheitsangaben – für den genannten Zweck bearbeiten. Du kannst die Einwilligung jederzeit widerrufen, indem du deine Angaben löschst oder uns kontaktierst. Ohne Notfallangaben ist eine Teilnahme [möglich / nicht möglich – bitte festlegen].

5. Wer Zugriff hat
- Das Organisationsteam eines Anlasses kann die Angaben der Teilnehmenden dieses Anlasses einsehen, und zwar nur bis zum Ablauf der Zugriffsfrist. Jeder Zugriff wird mit Begründung protokolliert und dir per E-Mail gemeldet.
- Administrator:innen des Vereins verwalten Konten und können auf Verlangen eine Datenauskunft erstellen. Auch diese Einsicht wird protokolliert und dir gemeldet.
- Im Notfall können wir die nötigen Angaben an Rettungskräfte, Ärztinnen und Ärzte oder Spitäler weitergeben.
- Auftragsbearbeiter: Hosting bei [Name und Sitz des Hosting-Anbieters], E-Mail-Versand über [Name und Sitz des E-Mail-Anbieters]. Diese bearbeiten die Daten nur in unserem Auftrag.
Eine Weitergabe an andere Dritte oder ein Verkauf der Daten findet nicht statt.

6. Datensicherheit
Notfall- und Gesundheitsangaben werden verschlüsselt gespeichert (AES-256-GCM). Passwörter werden nur als Hashwert gespeichert. Die Verbindung zur Anwendung ist verschlüsselt (HTTPS). Zugriff haben nur berechtigte Personen, und jeder Zugriff auf Notfallangaben wird protokolliert.

7. Aufbewahrung und Löschung
- Das Organisationsteam hat bis zum Ablauf der Zugriffsfrist Zugriff: Ende des Anlasses plus die festgelegte Anzahl Tage (Standard: {days} Tage).
- Anmeldungen ohne Konto werden danach automatisch gelöscht.
- Angaben in einem Konto bleiben gespeichert, bis du sie oder dein Konto löschst. Das kannst du jederzeit selbst unter «Mein Konto».
- Zugriffsprotokolle werden zusammen mit der Anmeldung gelöscht. Protokolle der Administrator:innen (mit Name und E-Mail-Adresse, ohne Notfallangaben) bleiben als Nachweis erhalten, auch nach dem Löschen eines Kontos.

8. Cookies
Wir verwenden nur technisch notwendige Cookies: ein Sitzungs-Cookie für die Anmeldung und ein Cookie für die gewählte Sprache. Es gibt keine Analyse-, Werbe- oder Tracking-Cookies und keine eingebundenen Dienste Dritter.

9. Bekanntgabe ins Ausland
Die Daten werden in [Land des Rechenzentrums, z. B. der Schweiz] gespeichert. [Falls Anbieter im Ausland: Land nennen und Garantien angeben, z. B. Angemessenheitsbeschluss des Bundesrats oder Standardvertragsklauseln.]

10. Deine Rechte
Du hast das Recht auf Auskunft über deine Daten (Art. 25 DSG), auf Berichtigung, auf Löschung, auf Herausgabe deiner Daten in einem gängigen Format (Art. 28 DSG) und darauf, deine Einwilligung zu widerrufen. Vieles kannst du selbst in deinem Konto erledigen. Für alle anderen Anliegen schreib uns an {email}. Wir antworten in der Regel innert 30 Tagen.

11. Beschwerde
Du kannst dich beim Eidgenössischen Datenschutz- und Öffentlichkeitsbeauftragten (EDÖB, www.edoeb.admin.ch) beschweren. Wohnst du in der EU oder im EWR, gilt zusätzlich die Datenschutz-Grundverordnung (DSGVO), und du kannst dich auch an die Aufsichtsbehörde deines Wohnsitzlandes wenden.

12. Änderungen
Wir können diese Datenschutzerklärung anpassen. Es gilt die hier veröffentlichte Fassung.
TXT,
'en' => <<<'TXT'
Privacy policy
Last updated: [date]

1. Controller
The controller responsible for processing your personal data in this application ({url}) is:
{club}, [street and number], [postcode and town], Switzerland
Email: {email}
Data protection contact: [first name last name, role]

2. Purpose
Participants in the association's events use this application to record their emergency information. We process this data only so that the organising team can inform relatives and support emergency services with important information in an emergency, and to manage accounts and events. It is not used for any other purpose (e.g. advertising or membership administration).

3. Data we process
- Account (optional): name, email address, language, password (stored only as a secure hash), role.
- Event registration: first name, last name, date of birth, phone, address, emergency contacts (name, relationship, phone), email addresses for access notifications.
- Health information (optional): blood type, health insurer, allergies, medication, pre-existing conditions, family doctor and further notes. Health data is sensitive personal data.
- Logs: who accessed a registration, when and for what reason; actions by administrators (e.g. password reset, data extract created); technical events without the content of your information.
- Server logs of the hosting provider: IP address, time and page requested. [retention period of server logs, e.g. 30 days]

4. Legal basis and consent
You provide your information voluntarily. By submitting your registration you expressly consent to us processing it – including health information – for the purpose described. You can withdraw your consent at any time by deleting your information or contacting us. Participation without emergency information is [possible / not possible – please decide].

5. Who has access
- The organising team of an event can view the information of that event's participants, only until the access period ends. Every access is logged with a reason and reported to you by email.
- The association's administrators manage accounts and can create a data extract on request. This access is also logged and reported to you.
- In an emergency we may pass the necessary information to emergency services, doctors or hospitals.
- Processors: hosting by [name and location of the hosting provider], email delivery by [name and location of the email provider]. They process the data only on our behalf.
We do not pass the data to any other third parties and never sell it.

6. Data security
Emergency and health information is stored encrypted (AES-256-GCM). Passwords are stored only as a hash. The connection to the application is encrypted (HTTPS). Only authorised persons have access, and every access to emergency information is logged.

7. Retention and deletion
- The organising team has access until the access period ends: end of the event plus the set number of days (default: {days} days).
- Registrations without an account are then deleted automatically.
- Information in an account is kept until you delete it or your account. You can do this yourself at any time under "My account".
- Access logs are deleted together with the registration. Administrator logs (with name and email address, without emergency information) are kept as evidence, even after an account is deleted.

8. Cookies
We only use technically necessary cookies: a session cookie for signing in and a cookie for the chosen language. There are no analytics, advertising or tracking cookies and no embedded third-party services.

9. Disclosure abroad
The data is stored in [country of the data centre, e.g. Switzerland]. [If a provider is abroad: name the country and the safeguards, e.g. adequacy decision of the Federal Council or standard contractual clauses.]

10. Your rights
You have the right to information about your data (Art. 25 FADP), to correction, to deletion, to receive your data in a common format (Art. 28 FADP) and to withdraw your consent. You can do much of this yourself in your account. For anything else, write to {email}. We usually reply within 30 days.

11. Complaints
You can lodge a complaint with the Federal Data Protection and Information Commissioner (FDPIC, www.edoeb.admin.ch). If you live in the EU or EEA, the General Data Protection Regulation (GDPR) also applies and you can also contact the supervisory authority of your country of residence.

12. Changes
We may update this privacy policy. The version published here applies.
TXT,
'fr' => <<<'TXT'
Déclaration de protection des données
État : [date]

1. Responsable
Le responsable du traitement de tes données personnelles dans cette application ({url}) est :
{club}, [rue et numéro], [NPA et localité], Suisse
E-mail : {email}
Interlocuteur·rice pour la protection des données : [prénom nom, fonction]

2. Finalité
Les participant·e·s aux manifestations de l’association saisissent leurs informations d’urgence dans cette application. Nous traitons ces données uniquement pour que l’équipe d’organisation puisse, en cas d’urgence, informer les proches et transmettre des informations importantes aux secours, ainsi que pour gérer les comptes et les manifestations. Elles ne sont utilisées à aucune autre fin (p. ex. publicité, gestion des membres).

3. Données traitées
- Compte (facultatif) : nom, adresse e-mail, langue, mot de passe (enregistré uniquement sous forme de hachage sécurisé), rôle.
- Inscription à une manifestation : prénom, nom, date de naissance, téléphone, adresse, contacts d’urgence (nom, lien, téléphone), adresses e-mail pour les notifications d’accès.
- Données de santé (facultatives) : groupe sanguin, caisse-maladie, allergies, médicaments, antécédents, médecin traitant et autres remarques. Les données de santé sont des données personnelles sensibles.
- Journaux : qui a consulté une inscription, quand et pour quelle raison ; actions des administrateur·rice·s (p. ex. réinitialisation de mot de passe, extrait de données) ; événements techniques sans le contenu de tes informations.
- Journaux du serveur de l’hébergeur : adresse IP, heure et page consultée. [durée de conservation des journaux du serveur, p. ex. 30 jours]

4. Base juridique et consentement
Tu fournis tes informations volontairement. En envoyant ton inscription, tu consens expressément à ce que nous les traitions – y compris les données de santé – pour la finalité décrite. Tu peux retirer ton consentement à tout moment en supprimant tes informations ou en nous contactant. Une participation sans informations d’urgence est [possible / impossible – à définir].

5. Qui a accès
- L’équipe d’organisation d’une manifestation peut consulter les informations des participant·e·s à cette manifestation, uniquement jusqu’à la fin du délai d’accès. Chaque accès est journalisé avec un motif et t’est signalé par e-mail.
- Les administrateur·rice·s de l’association gèrent les comptes et peuvent établir un extrait de données sur demande. Cette consultation est aussi journalisée et t’est signalée.
- En cas d’urgence, nous pouvons transmettre les informations nécessaires aux secours, aux médecins ou aux hôpitaux.
- Sous-traitants : hébergement chez [nom et siège de l’hébergeur], envoi des e-mails par [nom et siège du fournisseur e-mail]. Ils traitent les données uniquement pour notre compte.
Nous ne transmettons pas les données à d’autres tiers et ne les vendons jamais.

6. Sécurité des données
Les informations d’urgence et de santé sont enregistrées de manière chiffrée (AES-256-GCM). Les mots de passe sont enregistrés uniquement sous forme de hachage. La connexion à l’application est chiffrée (HTTPS). Seules les personnes autorisées y ont accès, et chaque accès aux informations d’urgence est journalisé.

7. Conservation et suppression
- L’équipe d’organisation a accès jusqu’à la fin du délai d’accès : fin de la manifestation plus le nombre de jours défini (par défaut : {days} jours).
- Les inscriptions sans compte sont ensuite supprimées automatiquement.
- Les informations d’un compte sont conservées jusqu’à ce que tu les supprimes ou supprimes ton compte. Tu peux le faire toi-même à tout moment sous « Mon compte ».
- Les journaux d’accès sont supprimés avec l’inscription. Les journaux des administrateur·rice·s (avec nom et adresse e-mail, sans informations d’urgence) sont conservés comme preuve, même après la suppression d’un compte.

8. Cookies
Nous utilisons uniquement des cookies techniquement nécessaires : un cookie de session pour la connexion et un cookie pour la langue choisie. Il n’y a pas de cookies d’analyse, de publicité ou de suivi, ni de services tiers intégrés.

9. Communication à l’étranger
Les données sont enregistrées en [pays du centre de données, p. ex. Suisse]. [Si un fournisseur est à l’étranger : indiquer le pays et les garanties, p. ex. décision d’adéquation du Conseil fédéral ou clauses contractuelles types.]

10. Tes droits
Tu as le droit d’obtenir des informations sur tes données (art. 25 LPD), de les faire rectifier ou supprimer, de les recevoir dans un format courant (art. 28 LPD) et de retirer ton consentement. Tu peux faire beaucoup de choses toi-même dans ton compte. Pour toute autre demande, écris-nous à {email}. Nous répondons en règle générale dans les 30 jours.

11. Réclamation
Tu peux déposer une réclamation auprès du Préposé fédéral à la protection des données et à la transparence (PFPDT, www.edoeb.admin.ch). Si tu habites dans l’UE ou l’EEE, le Règlement général sur la protection des données (RGPD) s’applique aussi et tu peux également t’adresser à l’autorité de contrôle de ton pays de résidence.

12. Modifications
Nous pouvons adapter cette déclaration. La version publiée ici fait foi.
TXT,
'it' => <<<'TXT'
Informativa sulla protezione dei dati
Stato: [data]

1. Titolare
Il titolare del trattamento dei tuoi dati personali in questa applicazione ({url}) è:
{club}, [via e numero civico], [NPA e località], Svizzera
E-mail: {email}
Referente per la protezione dei dati: [nome cognome, funzione]

2. Scopo
I partecipanti alle manifestazioni dell’associazione registrano in questa applicazione i loro dati di emergenza. Trattiamo questi dati esclusivamente affinché, in caso di emergenza, il team organizzativo possa informare i familiari e fornire informazioni importanti ai soccorritori, nonché per la gestione degli account e delle manifestazioni. Non li utilizziamo per altri scopi (p. es. pubblicità, gestione dei soci).

3. Dati trattati
- Account (facoltativo): nome, indirizzo e-mail, lingua, password (salvata solo come hash sicuro), ruolo.
- Iscrizione a una manifestazione: nome, cognome, data di nascita, telefono, indirizzo, contatti di emergenza (nome, relazione, telefono), indirizzi e-mail per le notifiche di accesso.
- Dati sanitari (facoltativi): gruppo sanguigno, cassa malati, allergie, medicamenti, malattie preesistenti, medico di famiglia e altre indicazioni. I dati sanitari sono dati personali degni di particolare protezione.
- Registri: chi ha consultato un’iscrizione, quando e per quale motivo; azioni degli amministratori (p. es. password reimpostata, estratto dei dati creato); eventi tecnici senza il contenuto dei tuoi dati.
- Registri del server dell’hosting: indirizzo IP, ora e pagina richiesta. [durata di conservazione dei registri del server, p. es. 30 giorni]

4. Base giuridica e consenso
Fornisci i tuoi dati volontariamente. Inviando l’iscrizione acconsenti espressamente al loro trattamento – compresi i dati sanitari – per lo scopo indicato. Puoi revocare il consenso in qualsiasi momento cancellando i tuoi dati o contattandoci. La partecipazione senza dati di emergenza è [possibile / non possibile – da definire].

5. Chi ha accesso
- Il team organizzativo di una manifestazione può consultare i dati dei partecipanti a quella manifestazione, solo fino alla scadenza del termine di accesso. Ogni accesso viene registrato con un motivo e ti viene notificato per e-mail.
- Gli amministratori dell’associazione gestiscono gli account e possono creare su richiesta un estratto dei dati. Anche questa consultazione viene registrata e ti viene notificata.
- In caso di emergenza possiamo trasmettere i dati necessari a soccorritori, medici od ospedali.
- Responsabili del trattamento: hosting presso [nome e sede del fornitore di hosting], invio e-mail tramite [nome e sede del fornitore e-mail]. Trattano i dati solo per nostro conto.
Non trasmettiamo i dati ad altri terzi e non li vendiamo mai.

6. Sicurezza dei dati
I dati di emergenza e sanitari sono salvati in forma cifrata (AES-256-GCM). Le password sono salvate solo come hash. La connessione all’applicazione è cifrata (HTTPS). Solo le persone autorizzate hanno accesso e ogni accesso ai dati di emergenza viene registrato.

7. Conservazione e cancellazione
- Il team organizzativo ha accesso fino alla scadenza del termine: fine della manifestazione più il numero di giorni stabilito (predefinito: {days} giorni).
- Le iscrizioni senza account vengono poi cancellate automaticamente.
- I dati di un account restano salvati finché non li cancelli tu o non cancelli l’account. Puoi farlo tu stesso/a in qualsiasi momento in «Il mio account».
- I registri degli accessi vengono cancellati insieme all’iscrizione. I registri degli amministratori (con nome e indirizzo e-mail, senza dati di emergenza) sono conservati come prova, anche dopo la cancellazione di un account.

8. Cookie
Utilizziamo solo cookie tecnicamente necessari: un cookie di sessione per l’accesso e un cookie per la lingua scelta. Non ci sono cookie di analisi, pubblicità o tracciamento né servizi di terzi integrati.

9. Comunicazione all’estero
I dati sono salvati in [paese del centro dati, p. es. Svizzera]. [Se un fornitore si trova all’estero: indicare il paese e le garanzie, p. es. decisione di adeguatezza del Consiglio federale o clausole contrattuali tipo.]

10. I tuoi diritti
Hai il diritto di ottenere informazioni sui tuoi dati (art. 25 LPD), di farli rettificare o cancellare, di riceverli in un formato comune (art. 28 LPD) e di revocare il consenso. Molte cose puoi farle tu stesso/a nel tuo account. Per tutto il resto scrivici a {email}. Di regola rispondiamo entro 30 giorni.

11. Reclamo
Puoi presentare reclamo all’Incaricato federale della protezione dei dati e della trasparenza (IFPDT, www.edoeb.admin.ch). Se risiedi nell’UE o nello SEE si applica anche il Regolamento generale sulla protezione dei dati (RGPD) e puoi rivolgerti anche all’autorità di controllo del tuo paese di residenza.

12. Modifiche
Possiamo modificare questa informativa. Fa stato la versione pubblicata qui.
TXT,
];
