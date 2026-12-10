import type { SymptomMatch } from "@mycare/lexicon-matcher";
import type { ClarificationQuestion, LanguageCode } from "@mycare/ruleset";
import type { TriageResult } from "@mycare/triage-engine";
import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { deviceApi, OfflineError } from "./api";
import { bundledBarangays, resolveBarangay } from "./barangays";
import { translatorFor } from "./i18n";
import { acceptAppUpdate, dismissRulesNotice, onUpdateState, postponeAppUpdate, type UpdateState } from "./updates";
import { AgeScreen, BarangayScreen, LanguageScreen, SplashScreen } from "./screens/Onboarding";
import { ProfileScreen, ageOn, bandForAge } from "./screens/Profile";
import { ClarifyScreen, InputScreen, ProcessingScreen } from "./screens/Check";
import { HomeScreen } from "./screens/Home";
import { UpdateNotice } from "./screens/UpdateNotice";
import { ResultScreen, TipsScreen, type PossibleIllnessState } from "./screens/Result";
import { SettingsScreen } from "./screens/Settings";
import { StorageErrorScreen } from "./screens/StorageError";
import {
  clearEverything,
  deleteStorage,
  ensurePatientNumber,
  readPrefs,
  writePrefs,
  type Barangay,
  type ChosenBarangay,
  type Prefs,
} from "./storage";
import {
  BundleUnavailable,
  classify,
  ensureRegistered,
  onSyncState,
  recordSession,
  refreshBundle,
  refreshFacilities,
  setupPending,
  startSync,
  type BundleBlocker,
  type SyncState,
} from "./sync";
import {
  buildSession,
  canonicalAnswer,
  chipsFor,
  localizedQuestion,
  matchSymptoms,
  questionsFor,
  resolveCodes,
  runTriage,
  symptomLabel,
  tipsFor,
  type TriageInputState,
} from "./triage";

type Screen =
  | "loading"
  | "storageError"
  | "splash"
  | "language"
  | "age"
  | "profile"
  | "barangay"
  | "home"
  | "input"
  | "clarify"
  | "processing"
  | "result"
  | "tips"
  | "settings";

interface Check {
  startedAt: string;
  text: string;
  picked: string[];
  answers: Record<string, string>;
  questions: ClarificationQuestion[];
  questionIndex: number;
  result?: TriageResult;
}

const emptyCheck = (): Check => ({
  startedAt: new Date().toISOString(),
  text: "",
  picked: [],
  answers: {},
  questions: [],
  questionIndex: 0,
});

/**
 * The patient app (Figures 17–29).
 *
 * A screen state machine rather than a router: there are no URLs to share, no
 * history to leave behind on a shared phone, and back always means the one
 * step the storyboard shows.
 *
 * What the patient types lives in this component's state for the length of one
 * check and is never written to disk (CLAUDE.md #8). Only resolved symptom
 * codes reach IndexedDB, and only those sync.
 */
export function App() {
  const [screen, setScreen] = useState<Screen>("loading");
  const [prefs, setPrefs] = useState<Prefs>({});
  const [barangays, setBarangays] = useState<Barangay[]>([]);
  const [choice, setChoice] = useState<ChosenBarangay>();
  // The server no longer has the barangay chosen from the shipped list.
  const [barangayGone, setBarangayGone] = useState(false);
  // True while the barangay screen was opened from Settings, not onboarding.
  const [changingBarangay, setChangingBarangay] = useState(false);
  const [check, setCheck] = useState<Check>(emptyCheck);
  const [possibleIllness, setPossibleIllness] = useState<PossibleIllnessState>();
  const illnessRequestId = useRef(0);
  const [sync, setSync] = useState<SyncState>({ pending: 0, syncing: false });
  const [updates, setUpdates] = useState<UpdateState>({ appReady: false, rulesUpdated: false });
  useEffect(() => onUpdateState(setUpdates), []);
  const [busy, setBusy] = useState(false);
  /*
   * Why the device has no rules, when it has none. Held as a reason rather
   * than a message so the screens can word it themselves: a 503 from a
   * reachable server used to be reported to the patient as "no internet",
   * which sends someone looking for signal they do not need.
   */
  const [blocker, setBlocker] = useState<BundleBlocker>();
  // Start over is waiting for another tab to let go of the database.
  const [storageBlocked, setStorageBlocked] = useState(false);
  const blockerFor = (e: unknown): BundleBlocker => (e instanceof BundleUnavailable ? e.reason : classify(e));
  const blockerBody = (reason: BundleBlocker) =>
    reason === "offline"
      ? t("needConnectionBody")
      : reason === "unpublished"
        ? t("noRulesBody")
        : reason === "busy"
          ? t("busyBody")
          : t("serverProblemBody");

  const language: LanguageCode = prefs.language ?? "en";
  const demoReports = import.meta.env.MODE === "demo";
  const t = useMemo(() => translatorFor(language), [language]);
  // `npm run dev:demo` only: draft vocabulary (./demo), loaded on demand so a
  // normal build never contains it.
  const [demo, setDemo] = useState<typeof import("./demo") | null>(null);
  useEffect(() => {
    if (import.meta.env.MODE === "demo") void import("./demo").then(setDemo);
  }, []);
  const bundle = useMemo(
    () => (demo ? demo.withDemoLexicon(prefs.bundle?.bundle) : prefs.bundle?.bundle),
    [demo, prefs.bundle]
  );

  // First paint: read what the device already knows, then decide where to land.
  useEffect(() => {
    void (async () => {
      let stored: Prefs;
      try {
        stored = await readPrefs();
      } catch {
        setScreen("storageError");
        return;
      }
      setPrefs(stored);
      setBarangays(stored.barangays ?? []);
      setScreen(stored.barangay && stored.ageConfirmed ? "home" : "splash");

      // Onboarded, or changed barangay, without signal last time: finish now if we can.
      if (stored.ageConfirmed && setupPending(stored)) {
        void completeSetup().catch((e: unknown) => setBlocker(blockerFor(e)));
      }

      if (stored.device) {
        void refreshBundle()
          .then((fresh) => {
            if (fresh) setPrefs((p) => ({ ...p, bundle: fresh }));
            setBlocker(undefined);
          })
          .catch((e: unknown) => setBlocker(blockerFor(e)));
        void refreshFacilities();
      }
    })();

    const stopSync = startSync();
    const stopListening = onSyncState(setSync);
    return () => {
      stopSync();
      stopListening();
    };
  }, []);

  const save = useCallback(async (changes: Partial<Prefs>) => {
    setPrefs(await writePrefs(changes));
  }, []);

  /**
   * The server's barangay list, fetched and cached when there is signal. A
   * failure is not an error the patient needs to see: the screen falls back
   * to the list shipped in the app (barangays.ts), and what is still missing
   * is explained on Home after they confirm.
   */
  const loadBarangays = useCallback(async () => {
    if (barangays.length > 0) return;
    try {
      const fetched = await deviceApi.barangays();
      setBarangays(fetched);
      await save({ barangays: fetched });
    } catch {
      /* No signal or no server: the shipped list stands in. */
    }
  }, [barangays.length, save]);

  /**
   * First contact with the server: resolve the chosen barangay to the
   * server's id (a choice from the shipped list has none), register
   * anonymously, and pull the ruleset.
   *
   * Runs when the patient confirms a barangay, when the app opens with setup
   * unfinished, and whenever the phone regains signal - so a phone onboarded
   * with no signal finishes by itself later. Safe to call any time: it does
   * nothing once the device is registered.
   *
   * Returns false when the server no longer has the chosen barangay (renamed
   * or removed): the choice is cleared and the patient is asked again, never
   * guessed. Throws when the server cannot be reached.
   */
  const completeSetup = useCallback(async (): Promise<boolean> => {
    const stored = await readPrefs();
    // Nothing to do unless the phone is unregistered, holds a barangay picked
    // offline from the shipped list, or has moved barangay since registering.
    if (!stored.barangay || !setupPending(stored)) return true;

    let id = stored.barangay.id;
    if (id === null) {
      const serverList = await deviceApi.barangays();
      setBarangays(serverList);
      const resolved = resolveBarangay(stored.barangay, serverList);
      if (!resolved) {
        setPrefs(await writePrefs({ barangays: serverList, barangay: undefined }));
        setChoice(undefined);
        setBarangayGone(true);
        setScreen("barangay");
        return false;
      }
      await writePrefs({ barangays: serverList, barangay: resolved });
      id = resolved.id;
    }

    await ensureRegistered(id);
    await refreshBundle(true);
    await refreshFacilities();
    setPrefs(await readPrefs());
    setBlocker(undefined);
    return true;
  }, []);

  // Signal is back: finish a setup that could not complete offline.
  useEffect(() => {
    const onOnline = () => void completeSetup().catch((e: unknown) => setBlocker(blockerFor(e)));
    window.addEventListener("online", onOnline);
    return () => window.removeEventListener("online", onOnline);
  }, [completeSetup]);

  /**
   * Confirming a barangay saves it at once - with no signal too - then tries
   * first contact. Offline, the patient still reaches home, where the banner
   * explains what is missing; setup finishes when signal returns.
   */
  async function confirmBarangay() {
    if (!choice) return;
    setBusy(true);
    setBlocker(undefined);
    setBarangayGone(false);
    let rechoose = false;
    try {
      await save({ barangay: choice });
      if (demoReports) {
        await ensurePatientNumber();
        setPrefs(await readPrefs());
      }
      rechoose = !(await completeSetup());
    } catch (e) {
      setBlocker(blockerFor(e));
    } finally {
      setBusy(false);
      setChangingBarangay(false);
      if (!rechoose) setScreen("home");
    }
  }

  const matches: SymptomMatch[] = useMemo(
    () => (bundle ? matchSymptoms(check.text, bundle.lexiconTerms) : []),
    [bundle, check.text]
  );

  const input: TriageInputState = { picked: check.picked, matches, answers: check.answers };
  const codes = useMemo(() => [...new Set([...matches.filter((m) => !m.negated).map((m) => m.symptomCode), ...check.picked])], [matches, check.picked]);

  /** Ask what needs asking, then evaluate (Figures 23, 24). */
  function startCheck() {
    if (!bundle) return;
    const questions = questionsFor(bundle, codes, language);
    setCheck((c) => ({ ...c, questions, questionIndex: 0 }));
    setScreen(questions.length > 0 ? "clarify" : "processing");
  }

  function answerQuestion(answerIndex: number) {
    if (!bundle) return;
    const question = check.questions[check.questionIndex];
    if (!question) return;

    const answers = { ...check.answers, [question.questionKey]: canonicalAnswer(bundle, question.questionKey, answerIndex) };
    const nextIndex = check.questionIndex + 1;
    setCheck((c) => ({ ...c, answers, questionIndex: nextIndex }));
    if (nextIndex >= check.questions.length) setScreen("processing");
  }

  /** The engine decides; the result is queued for sync and shown. */
  async function finishCheck() {
    // Never record a session without the server's barangay id. Unreachable in
    // practice - the rules only arrive after the id is resolved - but a
    // session counted under no barangay, or the wrong one, is the failure
    // this guard exists to make impossible.
    const barangayId = prefs.barangay?.id;
    if (!bundle || barangayId == null) return;

    const result = runTriage(bundle, input);
    setCheck((c) => ({ ...c, result }));
    setScreen("result");

    if (demoReports) {
      const requestId = ++illnessRequestId.current;
      const { present, negated } = resolveCodes(input);
      if (present.length === 0) {
        setPossibleIllness({ status: "insufficient" });
      } else if (!prefs.device?.token) {
        setPossibleIllness({ status: "unavailable" });
      } else {
        setPossibleIllness({ status: "loading" });
        const answers = Object.entries(input.answers).map(([questionKey, answer]) => ({ questionKey, answer }));
        void deviceApi.possibleIllness(prefs.device.token, present, negated, answers)
          .then(({ suggestions }) => {
            if (illnessRequestId.current !== requestId) return;
            setPossibleIllness(suggestions.length > 0
              ? { status: "ready", suggestions }
              : { status: "insufficient" });
          })
          .catch(() => {
            if (illnessRequestId.current === requestId) setPossibleIllness({ status: "unavailable" });
          });
      }
    }

    // The server does not know demo mode's invented content (./demo).
    if (demo?.isDemoOnly(codes, Object.keys(input.answers))) return;
    const patientNumber = demoReports ? await ensurePatientNumber() : undefined;
    await recordSession(
      buildSession({
        bundle,
        input,
        result,
        barangayId,
        language,
        startedAt: check.startedAt,
        patientNumber,
        // Worked out again from the birthday at each check, so a birthday moves the range on its own.
        ageBand: demoReports ? (prefs.birthDate ? bandFromBirthday(prefs.birthDate) : prefs.ageBand) : undefined,
        gender: demoReports ? prefs.gender : undefined,
        economicGroup: demoReports ? prefs.economicGroup : undefined,
      })
    );
  }

  function newCheck() {
    illnessRequestId.current += 1;
    setPossibleIllness(undefined);
    setCheck(emptyCheck());
    setScreen("home");
  }

  if (screen === "loading") {
    return (
      <div className="screen">
        <div className="grow">
          <div className="spinner" />
        </div>
      </div>
    );
  }

  if (screen === "storageError") {
    return (
      <StorageErrorScreen
        t={t}
        blocked={storageBlocked}
        onRetry={() => window.location.reload()}
        onStartOver={async () => {
          await deleteStorage(() => setStorageBlocked(true)).catch(() => undefined);
          window.location.reload();
        }}
      />
    );
  }

  const changeLanguage = (next: LanguageCode) => void save({ language: next });

  switch (screen) {
    case "splash":
      return <SplashScreen t={t} onStart={() => setScreen("language")} />;

    case "language":
      return (
        <LanguageScreen
          t={t}
          language={language}
          onSelect={(next) => void save({ language: next })}
          onContinue={() => setScreen("age")}
        />
      );

    case "age":
      return (
        <AgeScreen
          t={t}
          language={language}
          onLanguage={changeLanguage}
          onBack={() => setScreen("language")}
          onConfirm={() => {
            void save({ ageConfirmed: true });
            void loadBarangays();
            setScreen("barangay");
          }}
          // "Sessions where the user declines are not recorded" (Figure 19).
          onDecline={() => undefined}
        />
      );

    case "profile":
      return (
        <ProfileScreen
          t={t}
          initial={{
            fullName: prefs.fullName,
            birthDate: prefs.birthDate,
            phone: prefs.phone,
            ageBand: prefs.ageBand,
            gender: prefs.gender,
            economicGroup: prefs.economicGroup,
          }}
          barangay={prefs.barangay}
          onChangeBarangay={
            prefs.barangay
              ? () => {
                  setChoice(prefs.barangay);
                  setBarangayGone(false);
                  setChangingBarangay(true);
                  void loadBarangays();
                  setScreen("barangay");
                }
              : undefined
          }
          onBack={prefs.barangay ? () => setScreen("settings") : undefined}
          onContinue={async (profile) => {
            await save(profile);
            if (!prefs.barangay) void loadBarangays();
            setScreen(prefs.barangay ? "home" : "barangay");
          }}
        />
      );

    case "barangay":
      return (
        <BarangayScreen
          t={t}
          barangays={barangays.length > 0 ? barangays : bundledBarangays()}
          selected={choice ?? prefs.barangay}
          notice={barangayGone ? t("barangayNotFound") : undefined}
          changing={changingBarangay}
          busy={busy}
          error={blocker && blockerBody(blocker)}
          onBack={() => {
            if (changingBarangay) {
              setChangingBarangay(false);
              setChoice(undefined);
              setScreen("settings");
            } else {
              setScreen("age");
            }
          }}
          onSelect={(barangay) => {
            setChoice(barangay);
            setBarangayGone(false);
          }}
          onConfirm={() => void confirmBarangay()}
        />
      );

    case "home":
      return (
        <>
        <HomeScreen
          t={t}
          barangayName={prefs.barangay?.name ?? ""}
          language={language}
          onLanguage={changeLanguage}
          blocker={bundle ? undefined : (blocker ?? "offline")}
          facilities={prefs.facilities ?? []}
          barangayId={prefs.barangay?.id ?? null}
          onCheck={() => {
            setCheck(emptyCheck());
            setScreen("input");
          }}
          onSettings={() => setScreen("settings")}
        />
        <UpdateNotice
          t={t}
          appReady={updates.appReady}
          rulesUpdated={updates.rulesUpdated}
          onUpdateNow={acceptAppUpdate}
          onLater={postponeAppUpdate}
          onDismissRules={dismissRulesNotice}
        />
        </>
      );

    case "input":
      return (
        <InputScreen
          t={t}
          language={language}
          onLanguage={changeLanguage}
          text={check.text}
          onText={(text) => setCheck((c) => ({ ...c, text }))}
          chips={bundle ? chipsFor(bundle, language) : []}
          picked={check.picked}
          onToggleChip={(code) =>
            setCheck((c) => ({ ...c, picked: c.picked.includes(code) ? c.picked.filter((x) => x !== code) : [...c.picked, code] }))
          }
          matches={matches}
          // Typed words the lexicon does not know at all still go on: with no
          // symptom the engine falls back to RHU, never home (ADR-0001). A
          // negation alone ("walay hilanat") was understood and leaves nothing
          // to check, so it does not.
          canContinue={codes.length > 0 || (check.text.trim() !== "" && matches.length === 0)}
          onBack={() => setScreen("home")}
          onContinue={startCheck}
        />
      );

    case "clarify": {
      const question = check.questions[check.questionIndex];
      if (!question) {
        setScreen("processing");
        return null;
      }
      return (
        <ClarifyScreen
          t={t}
          language={language}
          onLanguage={changeLanguage}
          question={bundle ? localizedQuestion(bundle, question, language) : question}
          index={check.questionIndex}
          total={check.questions.length}
          onBack={() => (check.questionIndex === 0 ? setScreen("input") : setCheck((c) => ({ ...c, questionIndex: c.questionIndex - 1 })))}
          onAnswer={answerQuestion}
        />
      );
    }

    case "processing":
      return <ProcessingScreen t={t} onDone={() => void finishCheck()} />;

    case "result":
      return check.result && prefs.barangay ? (
        <ResultScreen
          t={t}
          language={language}
          onLanguage={changeLanguage}
          result={check.result}
          possibleIllness={demoReports ? possibleIllness : undefined}
          unrecognised={codes.length === 0}
          chips={bundle ? codes.map((code) => symptomLabel(bundle, code, language)) : codes}
          facilities={prefs.facilities ?? []}
          barangayId={prefs.barangay.id}
          patient={{
            name: prefs.fullName ?? undefined,
            age: prefs.birthDate ? (ageOn(prefs.birthDate, new Date().toLocaleDateString("en-CA", { timeZone: "Asia/Manila" })) ?? undefined) : undefined,
            phone: prefs.phone ?? undefined,
            barangay: prefs.barangay.name,
          }}
          onTips={
            bundle && tipsFor(bundle, check.result.tier, codes, language).length > 0 ? () => setScreen("tips") : undefined
          }
          onAgain={newCheck}
        />
      ) : null;

    case "tips":
      return check.result && bundle ? (
        <TipsScreen
          t={t}
          language={language}
          onLanguage={changeLanguage}
          tier={check.result.tier}
          tips={tipsFor(bundle, check.result.tier, codes, language)}
          onBack={() => setScreen("result")}
        />
      ) : null;

    case "settings":
      return (
        <SettingsScreen
          t={t}
          patientNumber={demoReports ? prefs.patientNumber : undefined}
          language={language}
          bundle={prefs.bundle}
          pending={sync.pending}
          lastSyncAt={prefs.lastSyncAt}
          barangayName={prefs.barangay?.name ?? ""}
          onLanguage={(next) => void save({ language: next })}
          onBack={() => setScreen("home")}
          onChangeBarangay={() => {
            setChoice(prefs.barangay);
            setBarangayGone(false);
            setChangingBarangay(true);
            void loadBarangays();
            setScreen("barangay");
          }}
          onEditProfile={demoReports ? () => setScreen("profile") : undefined}
          onStartOver={async () => {
            await clearEverything();
            setPrefs({});
            setChoice(undefined);
            setCheck(emptyCheck());
            setScreen("splash");
          }}
        />
      );

    default:
      return null;
  }
}

/** The synced age range for a stored birthday; null under 18 or for a bad date. */
function bandFromBirthday(birthDate: string): string | null {
  const age = ageOn(birthDate, new Date().toLocaleDateString("en-CA", { timeZone: "Asia/Manila" }));
  return age === null ? null : bandForAge(age);
}
