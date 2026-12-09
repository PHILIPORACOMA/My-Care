import type { LanguageCode } from "@mycare/ruleset";

/**
 * Patient-facing copy in English, Tagalog and Cebuano.
 *
 * ⚠️ REVIEW STATUS
 *
 * - **English (`en`) is the team's own wording**, taken from the design canvas
 *   "UI regeneration from storyboards" (Figures 17–29). Treat it as approved
 *   copy.
 * - **Tagalog (`tl`) and Cebuano (`ceb`) are DRAFTS written during
 *   implementation.** No native speaker and no clinician has reviewed them.
 *   They must be checked before the app is used by a patient, because several
 *   strings carry clinical weight: the three result verdicts, the advice under
 *   each, the disclaimer, and the emergency instruction.
 *
 * Nothing here is clinical *content* — no symptom names, no lexicon terms, no
 * health tips. Those live in the published ruleset and are authored by the
 * team (CLAUDE.md: never invent Cebuano or Tagalog symptom vocabulary).
 * The chip group headings (`group*`) name body areas, not symptoms, and are
 * never matched against typed text; their tl/ceb are drafts like the rest.
 *
 * The keys below are identical across the three dictionaries; a test enforces
 * that, so a missing translation can never silently fall back mid-screen.
 */

export const LANGUAGES: { code: LanguageCode; label: string; native: string }[] = [
  { code: "en", label: "English", native: "English" },
  { code: "tl", label: "Filipino", native: "Filipino (Tagalog)" },
  { code: "ceb", label: "Cebuano", native: "Cebuano (Bisaya)" },
];

const en = {
  // Figure 17
  tagline: "Your health guide, wherever you are.",
  worksOffline: "Works offline",
  offlineReady: "Offline ready",
  getStarted: "Get started",

  // Figures 18–20
  stepOf: "Step {n} of 3",
  chooseLanguage: "Choose your language",
  selectToContinue: "Select a language to continue",
  continue: "Continue",
  ageQuestion: "Are you 18 years old or older?",
  adultsOnly: "My Care is for adults only.",
  yesAdult: "Yes, I'm 18 or older",
  no: "No",
  ageDeclined: "My Care is for adults only. Please ask a health worker for help.",
  profileTitle: "Optional information",
  numericIdLabel: "Your numeric ID",
  editProfile: "Edit",
  profileIntro: "These broad categories help the health office count cases. No name or birthday is collected.",
  ageBandLabel: "Age range",
  genderLabel: "Gender",
  economicLabel: "Self-described economic group",
  preferNotToSay: "Prefer not to say",
  female: "Female",
  male: "Male",
  selfDescribed: "Another description",
  lowIncome: "Low income",
  middleIncome: "Middle income",
  highIncome: "High income",
  selectBarangay: "Select your barangay",
  searchBarangay: "Search barangay",
  confirmBarangay: "Confirm barangay",
  whyAsk: "Why do we ask?",
  whyAskBody:
    "Your barangay is the only location we record. It lets health workers see how many people in your area report the same symptoms. We never ask for your name and never use GPS.",
  barangayNotFound: "The health office's list no longer has the barangay you chose. Please choose it again.",
  back: "Back",

  // Figure 21
  hello: "Hello!",
  howAreYouFeeling: "How are you feeling today?",
  barangayLine: "Brgy. {barangay}, Carcar City",
  checkSymptoms: "Check symptoms",
  describeHowYouFeel: "Describe how you feel and we'll guide you.",
  notADiagnosisShort: "This is not a diagnosis. For guidance only.",
  settings: "Settings",

  // Figure 22
  whatAreYourSymptoms: "What are your symptoms?",
  symptomPlaceholder: "Describe how you feel, in your own words…",
  voiceInput: "Voice input",
  voiceNotSupported: "Voice input isn't supported yet. Please type your symptoms or tap one below.",
  orSelectCommon: "Or select a common symptom:",
  notADiagnosis: "This is not a diagnosis.",
  noSymptomsYet: "Type how you feel, or tap a symptom above.",
  noWordsMatched:
    "My Care doesn't recognise these words yet. Tap a symptom below if one fits, or continue and you'll be told where to go.",
  failSafeUnrecognised:
    "My Care could not recognise your symptoms, so to be safe, please have them checked at the Rural Health Unit. If they are severe or getting worse fast, go to the nearest hospital now.",
  noChipsYet: "Your health office has not published symptom words yet. You can still type how you feel.",
  // Chip groups (chip-groups.ts): body areas, never ordered by urgency.
  groupFever: "Fever and general",
  groupBreathing: "Breathing, nose and throat",
  groupHeart: "Heart and circulation",
  groupStomach: "Stomach and digestion",
  groupHead: "Head and nerves",
  groupSenses: "Eyes, ears and mouth",
  groupSkin: "Skin, wounds and bites",
  groupMuscles: "Muscles and joints",
  groupWomen: "Women's health and urination",
  groupOther: "Other",
  // Design A: the header line, the hint under the box, the shortcut tiles.
  inputLead: "Type in your own words, or tap what fits below. Nothing you write leaves this phone.",
  languageHint: "Cebuano, Tagalog or English",
  jumpToArea: "Jump to a body area",
  chipsSelected: "{n} selected",
  shortFever: "Fever",
  shortBreathing: "Breathing",
  shortHeart: "Heart",
  shortStomach: "Stomach",
  shortHead: "Head",
  shortSenses: "Eyes, ears",
  shortSkin: "Skin, bites",
  shortMuscles: "Muscles",
  shortWomen: "Women",
  shortOther: "Other",

  // Figure 23
  clarifyIntro: "A few more questions to ensure the right guidance.",
  questionCounter: "Question {n} of {total} · tap your answer",

  // Figure 24
  analyzing: "Analyzing your symptoms…",
  onDeviceAnalysis: "On-device analysis",

  // Figures 25–27
  resultHome: "Can be managed at home.",
  resultRhu: "Go to the nearest Rural Health Unit.",
  resultEmergency: "Seek emergency help immediately.",
  adviceHome: "Based on your symptoms, you can manage this at home. Rest and drink plenty of fluids.",
  adviceRhu: "You need to visit the Rural Health Unit within 24 hours. Show this screen to a health worker.",
  adviceEmergency:
    "Your symptoms may be serious. Go to a hospital immediately or call your barangay emergency hotline.",
  longDisclaimer: "This is not a diagnosis. Consult a doctor for recurring or worrying symptoms.",
  possibleIllnessTitle: "Possible condition",
  possibleIllnessWarning:
    "These AI suggestions are based on symptoms the app recognised. Some labels describe a symptom or injury because the cause is unclear. They are not a diagnosis. A health worker must confirm them. Follow the care advice above.",
  possibleIllnessLoading: "Checking possible conditions…",
  possibleIllnessUnavailable: "Suggestions are unavailable. Follow the care advice above.",
  possibleIllnessInsufficient: "Not enough coded information for a possible condition suggestion. Follow the care advice above.",
  viewHealthTips: "View health tips",
  checkAgain: "Check again",
  callForHelp: "Call for help",
  basedOn: "Based on what you told us",

  // Update notices (notice only: nothing here asks the patient to clear data)
  updateAppTitle: "A new version is ready",
  updateAppBody: "Update now to get the latest improvements. Checks waiting to send are kept.",
  updateNow: "Update now",
  updateLater: "Later",
  rulesUpdatedTitle: "Guidance updated",
  rulesUpdatedBody: "Your symptom guidance was updated. You do not need to clear or delete anything.",
  noticeOk: "OK",

  // Figure 28
  healthTips: "Health tips",
  showToHealthWorker: "Show this screen to your health worker.",
  noTips: "Your health office has not published tips for this result yet. Follow the guidance above.",

  // Figure 29
  language: "Language",
  dataAndStorage: "Data",
  lastUpdated: "Rules last updated: {when}",
  neverUpdated: "Rules not downloaded yet",
  waitingToSend: "{count} finished checks waiting to send",
  allSent: "Everything has been sent",
  aboutMyCare: "About My Care",
  aboutBody:
    "My Care checks symptoms on this phone. Your typed words stay here. Coded results, broad demographics and a random numeric ID are shared with the health office.",
  changeBarangay: "Change barangay",
  startOver: "Start over (clear data)",
  startOverConfirm: "This clears your numeric ID, demographics, settings and checks waiting to send. Earlier synced records stay at the health office. Continue?",
  cancel: "Cancel",
  tryAgain: "Try again",
  storageErrorTitle: "My Care can't open its storage on this phone",
  storageErrorBody:
    "Close any other My Care tabs and try again. If it keeps happening, start over: this clears your settings and any checks still waiting to send.",
  storageBlocked: "Another My Care tab is still open. Close it, and starting over finishes by itself.",

  // Connectivity and errors
  needConnectionTitle: "Connect once to get started",
  needConnectionBody:
    "My Care needs an internet connection the first time, to download the triage rules for your area. After that it works offline.",
  noRulesTitle: "Not ready yet",
  noRulesBody:
    "My Care reached the health office, but no triage rules have been published for your area yet. Your connection is fine — please try again later, or ask your barangay health worker.",
  serverProblemTitle: "Cannot reach the health office",
  serverProblemBody:
    "Your connection is working, but the health office system did not answer. Please try again in a little while.",
  busyTitle: "Too many tries for now",
  busyBody:
    "The health office answered, but this network has tried to set up My Care too many times. Please wait about an hour and try again.",
  retry: "Try again",
  offlineNotice: "You are offline. Your check still works, and results are sent when you have signal again.",
} as const;

export type CopyKey = keyof typeof en;
type Dictionary = Record<CopyKey, string>;

/** ⚠️ DRAFT — needs native speaker and clinical review before field use. */
const tl: Dictionary = {
  tagline: "Ang iyong gabay sa kalusugan, kahit saan.",
  worksOffline: "Gumagana offline",
  offlineReady: "Handa kahit walang internet",
  getStarted: "Magsimula",

  stepOf: "Hakbang {n} ng 3",
  chooseLanguage: "Piliin ang iyong wika",
  selectToContinue: "Pumili ng wika para magpatuloy",
  continue: "Magpatuloy",
  ageQuestion: "Ikaw ba ay 18 taong gulang o mas matanda?",
  adultsOnly: "Ang My Care ay para sa may edad na 18 pataas.",
  yesAdult: "Oo, 18 o mas matanda ako",
  no: "Hindi",
  ageDeclined: "Ang My Care ay para lamang sa nasa hustong gulang. Magpatulong sa isang health worker.",
  profileTitle: "Opsyonal na impormasyon",
  numericIdLabel: "Iyong numerong ID",
  editProfile: "Baguhin",
  profileIntro: "Tumutulong ang malalawak na kategoryang ito sa bilang ng kaso. Walang pangalan o petsa ng kapanganakan na kukunin.",
  ageBandLabel: "Saklaw ng edad",
  genderLabel: "Kasarian",
  economicLabel: "Sariling paglalarawan ng antas ng kabuhayan",
  preferNotToSay: "Ayaw sabihin",
  female: "Babae",
  male: "Lalaki",
  selfDescribed: "Ibang paglalarawan",
  lowIncome: "Mababang kita",
  middleIncome: "Katamtamang kita",
  highIncome: "Mataas na kita",
  selectBarangay: "Piliin ang iyong barangay",
  searchBarangay: "Maghanap ng barangay",
  confirmBarangay: "Kumpirmahin ang barangay",
  whyAsk: "Bakit namin itinatanong?",
  whyAskBody:
    "Ang barangay mo lang ang aming itinatala. Nakikita ng mga health worker kung ilan sa inyong lugar ang may parehong sintomas. Hindi namin hinihingi ang iyong pangalan at hindi kami gumagamit ng GPS.",
  barangayNotFound: "Wala na sa listahan ng health office ang barangay na pinili mo. Pakipiling muli.",
  back: "Bumalik",

  hello: "Kumusta!",
  howAreYouFeeling: "Kumusta ang pakiramdam mo ngayon?",
  barangayLine: "Brgy. {barangay}, Carcar City",
  checkSymptoms: "Suriin ang sintomas",
  describeHowYouFeel: "Ilarawan ang nararamdaman mo at kami ang gagabay sa iyo.",
  notADiagnosisShort: "Hindi ito diagnosis. Para lamang sa gabay.",
  settings: "Mga setting",

  whatAreYourSymptoms: "Ano ang iyong nararamdaman?",
  symptomPlaceholder: "Ilarawan ang nararamdaman mo, sa sarili mong salita…",
  voiceInput: "Pagsasalita",
  voiceNotSupported: "Hindi pa suportado ang pagsasalita. I-type ang iyong sintomas o pumili sa ibaba.",
  orSelectCommon: "O pumili ng karaniwang sintomas:",
  notADiagnosis: "Hindi ito diagnosis.",
  noSymptomsYet: "I-type ang nararamdaman mo, o pumindot ng sintomas sa itaas.",
  noWordsMatched:
    "Hindi pa kilala ng My Care ang mga salitang ito. Pumindot ng sintomas sa ibaba kung may angkop, o magpatuloy at sasabihin sa iyo kung saan pupunta.",
  failSafeUnrecognised:
    "Hindi nakilala ng My Care ang iyong mga sintomas, kaya para sigurado, magpatingin sa Rural Health Unit. Kung malala o mabilis lumalala, pumunta agad sa pinakamalapit na ospital.",
  noChipsYet:
    "Wala pang nailathalang mga salita para sa sintomas ang inyong health office. Maaari ka pa ring mag-type ng nararamdaman mo.",
  groupFever: "Lagnat at pangkalahatan",
  groupBreathing: "Paghinga, ilong at lalamunan",
  groupHeart: "Puso at sirkulasyon",
  groupStomach: "Tiyan at pagtunaw",
  groupHead: "Ulo at nerbiyos",
  groupSenses: "Mata, tainga at bibig",
  groupSkin: "Balat, sugat at kagat",
  groupMuscles: "Kalamnan at kasukasuan",
  groupWomen: "Kalusugan ng babae at pag-ihi",
  groupOther: "Iba pa",
  inputLead: "I-type sa sarili mong salita, o pumindot ng angkop sa ibaba. Hindi umaalis sa teleponong ito ang anumang isinulat mo.",
  languageHint: "Cebuano, Tagalog o Ingles",
  jumpToArea: "Pumunta sa bahagi ng katawan",
  chipsSelected: "{n} ang napili",
  shortFever: "Lagnat",
  shortBreathing: "Paghinga",
  shortHeart: "Puso",
  shortStomach: "Tiyan",
  shortHead: "Ulo",
  shortSenses: "Mata, tainga",
  shortSkin: "Balat, kagat",
  shortMuscles: "Kalamnan",
  shortWomen: "Babae",
  shortOther: "Iba pa",

  clarifyIntro: "Ilang tanong pa para masiguro ang tamang gabay.",
  questionCounter: "Tanong {n} ng {total} · pindutin ang iyong sagot",

  analyzing: "Sinusuri ang iyong mga sintomas…",
  onDeviceAnalysis: "Sinusuri sa iyong telepono",

  resultHome: "Maaaring alagaan sa bahay.",
  resultRhu: "Pumunta sa pinakamalapit na Rural Health Unit.",
  resultEmergency: "Humingi agad ng emergency na tulong.",
  adviceHome:
    "Batay sa iyong mga sintomas, maaari mo itong alagaan sa bahay. Magpahinga at uminom ng maraming tubig.",
  adviceRhu:
    "Kailangan mong pumunta sa Rural Health Unit sa loob ng 24 oras. Ipakita ang screen na ito sa health worker.",
  adviceEmergency:
    "Maaaring malubha ang iyong mga sintomas. Pumunta agad sa ospital o tumawag sa emergency hotline ng inyong barangay.",
  longDisclaimer: "Hindi ito diagnosis. Kumonsulta sa doktor kung paulit-ulit o nakababahala ang sintomas.",
  possibleIllnessTitle: "Posibleng kondisyon",
  possibleIllnessWarning:
    "Ang mga mungkahing ito ng AI ay batay sa mga sintomas na nakilala ng app. May mga label na naglalarawan lamang ng sintomas o pinsala dahil hindi pa malinaw ang sanhi. Hindi ito diagnosis. Kailangang kumpirmahin ito ng health worker. Sundin ang payo sa itaas.",
  possibleIllnessLoading: "Sinusuri ang mga posibleng kondisyon…",
  possibleIllnessUnavailable: "Hindi makapagbigay ng mungkahi ngayon. Sundin ang payo sa itaas.",
  possibleIllnessInsufficient: "Kulang ang impormasyong nakilala ng app para magmungkahi ng posibleng kondisyon. Sundin ang payo sa itaas.",
  viewHealthTips: "Tingnan ang mga payo sa kalusugan",
  checkAgain: "Suriin muli",
  callForHelp: "Tumawag para sa tulong",
  basedOn: "Batay sa sinabi mo sa amin",

  updateAppTitle: "May bagong bersyon na",
  updateAppBody:
    "I-update ngayon para makuha ang mga pinakabagong pagbabago. Mananatili ang mga pagsusuring hinihintay pang maipadala.",
  updateNow: "I-update ngayon",
  updateLater: "Mamaya na",
  rulesUpdatedTitle: "Na-update ang gabay",
  rulesUpdatedBody: "Na-update ang gabay sa mga sintomas. Wala kang kailangang i-clear o burahin.",
  noticeOk: "OK",

  healthTips: "Mga payo sa kalusugan",
  showToHealthWorker: "Ipakita ang screen na ito sa iyong health worker.",
  noTips:
    "Wala pang nailathalang payo ang inyong health office para sa resultang ito. Sundin ang gabay sa itaas.",

  language: "Wika",
  dataAndStorage: "Datos",
  lastUpdated: "Huling update ng mga panuntunan: {when}",
  neverUpdated: "Hindi pa na-download ang mga panuntunan",
  waitingToSend: "{count} natapos na pagsusuri ang naghihintay maipadala",
  allSent: "Naipadala na ang lahat",
  aboutMyCare: "Tungkol sa My Care",
  aboutBody:
    "Sinusuri ng My Care ang sintomas sa teleponong ito. Dito lang ang mga salitang isinulat mo. Ibinabahagi sa health office ang mga code, malawak na demograpiya, at random na numerong ID.",
  changeBarangay: "Palitan ang barangay",
  startOver: "Magsimula muli (burahin ang datos)",
  startOverConfirm:
    "Buburahin nito ang numerong ID, demograpiya, settings, at mga pagsusuring hindi pa naipapadala. Mananatili sa health office ang naipadalang rekord. Magpatuloy?",
  cancel: "Kanselahin",
  tryAgain: "Subukang muli",
  storageErrorTitle: "Hindi mabuksan ng My Care ang storage nito sa teleponong ito",
  storageErrorBody:
    "Isara ang ibang tab ng My Care at subukang muli. Kung patuloy itong mangyari, magsimula muli: buburahin nito ang iyong settings at ang mga check na hindi pa naipapadala.",
  storageBlocked: "May nakabukas pang ibang tab ng My Care. Isara ito, at kusang matatapos ang pagsisimula muli.",

  needConnectionTitle: "Kumonekta muna nang isang beses",
  needConnectionBody:
    "Kailangan ng My Care ng internet sa unang pagkakataon, para ma-download ang mga panuntunan sa triage para sa inyong lugar. Pagkatapos nito, gumagana na ito offline.",
  noRulesTitle: "Hindi pa handa",
  noRulesBody:
    "Naabot ng My Care ang health office, pero wala pang nailalathalang panuntunan sa triage para sa inyong lugar. Maayos ang inyong koneksyon — subukan muli mamaya, o magtanong sa inyong barangay health worker.",
  serverProblemTitle: "Hindi maabot ang health office",
  serverProblemBody:
    "Gumagana ang inyong koneksyon, pero hindi sumagot ang sistema ng health office. Pakisubukan muli maya-maya.",
  busyTitle: "Masyadong maraming pagsubok",
  busyBody:
    "Sumagot ang health office, pero masyadong maraming beses nang sinubukang i-set up ang My Care mula sa network na ito. Maghintay ng mga isang oras at subukan muli.",
  retry: "Subukan muli",
  offlineNotice:
    "Offline ka ngayon. Gumagana pa rin ang pagsusuri, at ipapadala ang resulta kapag may signal ka na ulit.",
};

/** ⚠️ DRAFT — needs native speaker and clinical review before field use. */
const ceb: Dictionary = {
  tagline: "Ang imong giya sa panglawas, bisan asa ka.",
  worksOffline: "Molihok bisan walay internet",
  offlineReady: "Andam bisan offline",
  getStarted: "Sugdi",

  stepOf: "Lakang {n} sa 3",
  chooseLanguage: "Pilia ang imong pinulongan",
  selectToContinue: "Pagpili ug pinulongan aron magpadayon",
  continue: "Padayon",
  ageQuestion: "Ikaw ba 18 anyos o mas magulang?",
  adultsOnly: "Ang My Care para sa 18 anyos pataas.",
  yesAdult: "Oo, 18 o mas magulang ko",
  no: "Dili",
  ageDeclined: "Ang My Care para ra sa mga hamtong. Palihug pangayo ug tabang sa health worker.",
  profileTitle: "Opsyonal nga impormasyon",
  numericIdLabel: "Imong numerong ID",
  editProfile: "Usba",
  profileIntro: "Kining halapad nga mga kategoriya makatabang sa pag-ihap sa mga kaso. Walay ngalan o petsa sa pagkatawo nga kuhaon.",
  ageBandLabel: "Han-ay sa edad",
  genderLabel: "Gender",
  economicLabel: "Kaugalingong paghulagway sa kahimtang sa panginabuhi",
  preferNotToSay: "Dili isulti",
  female: "Babaye",
  male: "Lalaki",
  selfDescribed: "Laing paghulagway",
  lowIncome: "Ubos nga kita",
  middleIncome: "Tunga-tungang kita",
  highIncome: "Taas nga kita",
  selectBarangay: "Pilia ang imong barangay",
  searchBarangay: "Pangitaa ang barangay",
  confirmBarangay: "Kumpirmaha ang barangay",
  whyAsk: "Nganong among gipangutana?",
  whyAskBody:
    "Ang imong barangay ra ang among girekord. Makita sa mga health worker kung pila ka tawo sa inyong lugar ang parehas ug sintomas. Wala mi mangayo sa imong ngalan ug wala mi mogamit ug GPS.",
  barangayNotFound: "Wala na sa lista sa health office ang barangay nga imong gipili. Palihug pilia pag-usab.",
  back: "Balik",

  hello: "Kumusta!",
  howAreYouFeeling: "Kumusta imong pamati karon?",
  barangayLine: "Brgy. {barangay}, Carcar City",
  checkSymptoms: "Susiha ang sintomas",
  describeHowYouFeel: "Isulti kung unsa imong gibati ug kami ang mogiya nimo.",
  notADiagnosisShort: "Dili kini diagnosis. Giya lamang.",
  settings: "Mga setting",

  whatAreYourSymptoms: "Unsa imong gibati?",
  symptomPlaceholder: "Isulat kung unsa imong gibati, sa imong kaugalingong pulong…",
  voiceInput: "Pagsulti",
  voiceNotSupported: "Dili pa suportado ang pagsulti. I-type ang imong sintomas o pagpili sa ubos.",
  orSelectCommon: "O pagpili ug komon nga sintomas:",
  notADiagnosis: "Dili kini diagnosis.",
  noSymptomsYet: "I-type kung unsa imong gibati, o i-tap ang sintomas sa taas.",
  noWordsMatched:
    "Wala pa mailhi sa My Care kini nga mga pulong. I-tap ang sintomas sa ubos kung naay haom, o padayon ug isulti kanimo kung asa moadto.",
  failSafeUnrecognised:
    "Wala mailhi sa My Care ang imong mga sintomas, busa aron sigurado, palihug pasusi sa Rural Health Unit. Kung grabe o paspas nga mograbe, adto dayon sa pinakaduol nga ospital.",
  noChipsYet:
    "Wala pa nakapatik ug mga pulong para sa sintomas ang inyong health office. Makasulat gihapon ka sa imong gibati.",
  groupFever: "Hilanat ug kinatibuk-an",
  groupBreathing: "Pagginhawa, ilong ug tutunlan",
  groupHeart: "Kasingkasing ug sirkulasyon",
  groupStomach: "Tiyan ug paghilis",
  groupHead: "Ulo ug nerbiyos",
  groupSenses: "Mata, dalunggan ug baba",
  groupSkin: "Panit, samad ug pinaak",
  groupMuscles: "Kaunuran ug lutahan",
  groupWomen: "Panglawas sa babaye ug pag-ihi",
  groupOther: "Uban pa",
  inputLead: "I-type sa imong kaugalingong pulong, o i-tap ang haom sa ubos. Dili mobiya niining telepono ang bisan unsa nga imong gisulat.",
  languageHint: "Cebuano, Tagalog o Iningles",
  jumpToArea: "Adto sa bahin sa lawas",
  chipsSelected: "{n} ang napili",
  shortFever: "Hilanat",
  shortBreathing: "Pagginhawa",
  shortHeart: "Kasingkasing",
  shortStomach: "Tiyan",
  shortHead: "Ulo",
  shortSenses: "Mata, dalunggan",
  shortSkin: "Panit, pinaak",
  shortMuscles: "Kaunuran",
  shortWomen: "Babaye",
  shortOther: "Uban pa",

  clarifyIntro: "Pipila pa ka pangutana aron masiguro ang husto nga giya.",
  questionCounter: "Pangutana {n} sa {total} · i-tap ang imong tubag",

  analyzing: "Gisusi ang imong mga sintomas…",
  onDeviceAnalysis: "Gisusi sa imong telepono",

  resultHome: "Mahimong atimanon sa balay.",
  resultRhu: "Adto sa pinakaduol nga Rural Health Unit.",
  resultEmergency: "Pangayo dayon ug emergency nga tabang.",
  adviceHome:
    "Base sa imong mga sintomas, mahimo nimo kini atimanon sa balay. Pagpahulay ug pag-inom ug daghang tubig.",
  adviceRhu:
    "Kinahanglan ka moadto sa Rural Health Unit sulod sa 24 ka oras. Ipakita kini nga screen sa health worker.",
  adviceEmergency:
    "Ang imong mga sintomas mahimong grabe. Adto dayon sa ospital o tawagi ang emergency hotline sa inyong barangay.",
  longDisclaimer: "Dili kini diagnosis. Pagkonsulta sa doktor kung magbalik-balik o makahasol ang sintomas.",
  possibleIllnessTitle: "Posibleng kondisyon",
  possibleIllnessWarning:
    "Kini nga mga sugyot sa AI base sa mga sintomas nga nailhan sa app. Ang ubang ngalan naghulagway lang sa sintomas o kadaot kay wala pa mahibaloi ang hinungdan. Dili kini diagnosis. Kinahanglang kumpirmahon kini sa health worker. Sunda ang giya sa taas.",
  possibleIllnessLoading: "Gisusi ang posibleng mga kondisyon…",
  possibleIllnessUnavailable: "Dili makahatag og mga sugyot karon. Sunda ang giya sa taas.",
  possibleIllnessInsufficient: "Kulang ang impormasyon nga nailhan sa app aron mosugyot og posibleng kondisyon. Sunda ang giya sa taas.",
  viewHealthTips: "Tan-awa ang mga tambag sa panglawas",
  checkAgain: "Susiha pag-usab",
  callForHelp: "Tawag para sa tabang",
  basedOn: "Base sa imong gisulti",

  updateAppTitle: "Naa nay bag-ong bersyon",
  updateAppBody:
    "I-update karon aron makuha ang pinakabag-o nga mga kausaban. Magpabilin ang mga pagsusi nga naghulat pa nga ipadala.",
  updateNow: "I-update karon",
  updateLater: "Sunod na lang",
  rulesUpdatedTitle: "Gi-update ang giya",
  rulesUpdatedBody: "Gi-update ang giya sa mga sintomas. Wala kay kinahanglan nga i-clear o papason.",
  noticeOk: "OK",

  healthTips: "Mga tambag sa panglawas",
  showToHealthWorker: "Ipakita kini nga screen sa imong health worker.",
  noTips:
    "Wala pa nakapatik ug tambag ang inyong health office para niini nga resulta. Sunda ang giya sa taas.",

  language: "Pinulongan",
  dataAndStorage: "Datos",
  lastUpdated: "Katapusang update sa mga lagda: {when}",
  neverUpdated: "Wala pa na-download ang mga lagda",
  waitingToSend: "{count} nahuman nga pagsusi ang naghulat ipadala",
  allSent: "Napadala na ang tanan",
  aboutMyCare: "Mahitungod sa My Care",
  aboutBody:
    "Gisusi sa My Care ang mga sintomas niining telepono. Dinhi ra ang imong gisulat. Ipaambit sa health office ang mga code, halapad nga demograpiya, ug random nga numerong ID.",
  changeBarangay: "Usba ang barangay",
  startOver: "Sugdi pag-usab (papasa ang datos)",
  startOverConfirm:
    "Mapapas niini ang numerong ID, demograpiya, settings, ug mga pagsusi nga wala pa naipadala. Magpabilin sa health office ang mga rekord nga naipadala na. Padayon?",
  cancel: "Kanselahon",
  tryAgain: "Sulayi pag-usab",
  storageErrorTitle: "Dili maablihan sa My Care ang storage niini niining telepono",
  storageErrorBody:
    "Sirad-i ang ubang tab sa My Care ug sulayi pag-usab. Kung magpadayon kini, sugdi pag-usab: mapapas ang imong settings ug ang mga check nga wala pa napadala.",
  storageBlocked: "Naa pay laing tab sa My Care nga abli. Sirad-i kini, ug kusang mahuman ang pagsugod pag-usab.",

  needConnectionTitle: "Kumonekta usa sa makausa",
  needConnectionBody:
    "Nagkinahanglan ang My Care ug internet sa unang higayon, aron ma-download ang mga lagda sa triage para sa inyong lugar. Human niini, molihok na kini bisan offline.",
  noRulesTitle: "Dili pa andam",
  noRulesBody:
    "Naabot sa My Care ang health office, apan wala pay gipatik nga mga lagda sa triage para sa inyong lugar. Maayo ang inyong koneksyon — sulayi pag-usab unya, o pangutana sa inyong barangay health worker.",
  serverProblemTitle: "Dili maabot ang health office",
  serverProblemBody:
    "Naglihok ang inyong koneksyon, apan wala mitubag ang sistema sa health office. Palihug sulayi pag-usab sa makadiyot.",
  busyTitle: "Daghan kaayong pagsulay",
  busyBody:
    "Mitubag ang health office, apan daghan na kaayong higayon nga gisulayan pag-set up ang My Care gikan niining network. Paghulat og mga usa ka oras ug sulayi pag-usab.",
  retry: "Sulayi pag-usab",
  offlineNotice:
    "Offline ka karon. Molihok gihapon ang pagsusi, ug ipadala ang resulta kung naa na kay signal.",
};

export const DICTIONARIES: Record<LanguageCode, Dictionary> = { en, tl, ceb };

/**
 * Look up a string, filling {placeholders}.
 *
 * A missing key falls back to English rather than showing a key name — but the
 * dictionaries are key-identical by test, so that path should be unreachable.
 */
export function translate(language: LanguageCode, key: CopyKey, values: Record<string, string | number> = {}): string {
  const template = DICTIONARIES[language]?.[key] ?? en[key];

  return Object.entries(values).reduce<string>(
    (text, [name, value]) => text.replace(new RegExp(`\\{${name}\\}`, "g"), String(value)),
    template
  );
}

export type Translator = (key: CopyKey, values?: Record<string, string | number>) => string;

export function translatorFor(language: LanguageCode): Translator {
  return (key, values) => translate(language, key, values);
}
