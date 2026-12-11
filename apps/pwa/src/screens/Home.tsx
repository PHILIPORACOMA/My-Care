import type { LanguageCode } from "@mycare/ruleset";
import { useRef } from "react";
import { emergencyNumber } from "../emergency";
import type { Translator } from "../i18n";
import type { Facility } from "../storage";
import type { BundleBlocker } from "../sync";
import { Icon, type IconName } from "./Icon";
import { CareMark, LanguagePill, OfflineBadge } from "./parts";

/*
 * Four reasons a device can have no rules, and they are not interchangeable:
 * the patient can fix the first by finding signal, can only wait out the
 * third (too many setup attempts from one network), and cannot fix the other
 * two at all. Telling them apart is the difference between a useful screen
 * and one that sends someone up a hill for nothing.
 */
const BLOCKER_TITLE: Record<BundleBlocker, "needConnectionTitle" | "noRulesTitle" | "busyTitle" | "serverProblemTitle"> = {
  offline: "needConnectionTitle",
  unpublished: "noRulesTitle",
  busy: "busyTitle",
  server: "serverProblemTitle",
};

const BLOCKER_BODY: Record<BundleBlocker, "needConnectionBody" | "noRulesBody" | "busyBody" | "serverProblemBody"> = {
  offline: "needConnectionBody",
  unpublished: "noRulesBody",
  busy: "busyBody",
  server: "serverProblemBody",
};

const STEPS: { icon: IconName; title: "step1Title" | "step2Title" | "step3Title"; body: "step1Body" | "step2Body" | "step3Body" }[] = [
  { icon: "search", title: "step1Title", body: "step1Body" },
  { icon: "info", title: "step2Title", body: "step2Body" },
  { icon: "clinic", title: "step3Title", body: "step3Body" },
];

function Arrow() {
  return (
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2.4} strokeLinecap="round" aria-hidden="true">
      <path d="M5 12h14M13 6l6 6-6 6" />
    </svg>
  );
}

/**
 * Figure 21, Home Page — "the persistent landing state for every return visit:
 * no login, no history, and no personal data displayed."
 *
 * Laid out as a landing page: the greeting and the one action first, then how
 * a check works, then what to do in an emergency without using the app at
 * all. On a wide screen a picture of the symptom check sits beside the
 * greeting; it is decorative and starts a check when clicked, like the button.
 * The emergency number is the same one the emergency result calls.
 */
export function HomeScreen(props: {
  t: Translator;
  barangayName: string;
  language: LanguageCode;
  onLanguage: (language: LanguageCode) => void;
  blocker?: BundleBlocker;
  facilities?: Facility[];
  barangayId?: number | null;
  onCheck: () => void;
  onSettings: () => void;
}) {
  const { t } = props;
  const steps = useRef<HTMLElement>(null);
  const number = emergencyNumber(props.facilities ?? [], props.barangayId ?? null);

  return (
    <div className="screen screen-home">
      <div className="top-row">
        <div className="home-brand">
          <span className="home-brand-mark">
            <CareMark size={22} />
          </span>
          <span className="home-brand-text">
            <strong>My Care</strong>
            <small>{t("brandSub")}</small>
          </span>
        </div>
        <div className="row-inline">
          <span className="home-status">
            <OfflineBadge t={t} />
          </span>
          <LanguagePill t={t} language={props.language} onChange={props.onLanguage} />
          <button className="icon-btn icon-btn-round" onClick={props.onSettings} aria-label={t("settings")}>
            <Icon name="gear" size={20} />
          </button>
        </div>
      </div>

      <section className="home-hero">
        <div className="home-intro">
          <p className="home-eyebrow">
            <Icon name="mapPin" size={15} />
            <span>{t("hello")}</span>
            <span aria-hidden="true">·</span>
            <strong>{t("barangayLine", { barangay: props.barangayName })}</strong>
          </p>
          <h1 className="home-title">{t("howAreYouFeeling")}</h1>
          <p className="home-lead">{t("homeLead")}</p>

          {props.blocker ? (
            <div className="banner banner-warn home-blocker">
              <strong>{t(BLOCKER_TITLE[props.blocker])}</strong>
              <br />
              {t(BLOCKER_BODY[props.blocker])}
            </div>
          ) : (
            <div className="home-actions">
              <button className="btn home-cta" onClick={props.onCheck}>
                {t("checkSymptoms")}
                <Arrow />
              </button>
              <button className="btn btn-outline home-how" onClick={() => steps.current?.scrollIntoView({ behavior: "smooth", block: "start" })}>
                {t("howItWorks")}
              </button>
            </div>
          )}

          <ul className="home-proof">
            <li>
              <span className="home-proof-icon" aria-hidden="true">
                <Icon name="check" size={16} />
              </span>
              {t("proofSignal")}
            </li>
            <li>
              <span className="home-proof-icon" aria-hidden="true">
                <Icon name="globe" size={16} />
              </span>
              {t("proofLanguages")}
            </li>
            <li>
              <span className="home-proof-icon" aria-hidden="true">
                <Icon name="user" size={16} />
              </span>
              {t("proofPrivate")}
            </li>
          </ul>
        </div>

        {/* Wide screens only: a picture of the check. Clicking it starts one. */}
        <div className="home-preview" aria-hidden="true" onClick={props.blocker ? undefined : props.onCheck}>
          <div className="home-preview-app">
            <div className="home-preview-head">
              <span className="home-preview-kicker">My Care</span>
              <span className="home-preview-title">{t("whatAreYourSymptoms")}</span>
              <span className="home-preview-bar">
                <i />
              </span>
            </div>
            <div className="home-preview-body">
              <span className="home-preview-input">{t("symptomPlaceholder")}</span>
              <span className="home-preview-chips">
                <span className="on">
                  <Icon name="check" size={13} />
                  {t("shortFever")}
                </span>
                <span className="on">
                  <Icon name="check" size={13} />
                  {t("shortBreathing")}
                </span>
                <span>{t("shortHead")}</span>
                <span>{t("shortStomach")}</span>
                <span>{t("shortSkin")}</span>
              </span>
              <span className="home-preview-btn">
                {t("continue")}
                <Arrow />
              </span>
            </div>
          </div>
          <div className="home-preview-badge">
            <span className="home-preview-badge-icon">
              <Icon name="check" size={15} />
            </span>
            <span>
              {t("previewSaved")}
              <small>{t("previewSends")}</small>
            </span>
          </div>
          <div className="home-preview-result">
            <span className="home-preview-result-icon">
              <Icon name="clinic" size={22} />
            </span>
            <span>
              <small>{t("previewResult")}</small>
              <strong>{t("tierRhuShort")}</strong>
              <span>{t("resultRhu")}</span>
            </span>
          </div>
        </div>
      </section>

      <section className="home-steps" ref={steps}>
        <p className="home-kicker">{t("howItWorks")}</p>
        <h2 className="home-h2">{t("stepsTitle")}</h2>
        <p className="home-sub">{t("stepsSub")}</p>
        <ol className="home-step-list">
          {STEPS.map((step, i) => (
            <li key={step.title} className="home-step">
              <span className="home-step-n" aria-hidden="true">
                0{i + 1}
              </span>
              <span className="home-step-icon" aria-hidden="true">
                <Icon name={step.icon} size={22} />
              </span>
              <h3>{t(step.title)}</h3>
              <p>{t(step.body)}</p>
              {i === 2 && (
                <span className="home-tiers">
                  <span className="home-tier home-tier-home">{t("tierHomeShort")}</span>
                  <span className="home-tier home-tier-rhu">{t("tierRhuShort")}</span>
                  <span className="home-tier home-tier-emergency">{t("tierEmergencyShort")}</span>
                </span>
              )}
            </li>
          ))}
        </ol>
      </section>

      <section className="home-band">
        <div className="home-er">
          <div>
            <p className="home-er-kicker">{t("emergencyKicker")}</p>
            <h2>{t("emergencyTitle")}</h2>
            <p>{t("emergencyBody")}</p>
          </div>
          <a className="home-call" href={`tel:${number}`}>
            <Icon name="phone" size={20} />
            {t("callNumber", { number })}
          </a>
        </div>
        <div className="home-note">
          <span className="home-note-icon" aria-hidden="true">
            <Icon name="info" size={22} />
          </span>
          <div>
            <h2>{t("guideTitle")}</h2>
            <p>{t("guideBody")}</p>
          </div>
        </div>
      </section>

      <p className="disclaimer">{t("notADiagnosisShort")}</p>
    </div>
  );
}
