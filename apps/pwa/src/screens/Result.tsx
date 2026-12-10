import type { HealthTip, LanguageCode, Tier } from "@mycare/ruleset";
import type { TriageResult } from "@mycare/triage-engine";
import type { PossibleIllnessSuggestion } from "../api";
import type { CopyKey, Translator } from "../i18n";
import { emergencyNumber } from "../emergency";
import type { Facility } from "../storage";
import { Icon, type IconName } from "./Icon";
import { LanguagePill, OfflineBadge } from "./parts";

const VERDICT: Record<Tier, CopyKey> = {
  home: "resultHome",
  rhu: "resultRhu",
  emergency: "resultEmergency",
};

const ADVICE: Record<Tier, CopyKey> = {
  home: "adviceHome",
  rhu: "adviceRhu",
  emergency: "adviceEmergency",
};

const MARK: Record<Tier, IconName> = { home: "home", rhu: "clinic", emergency: "alert" };

export type PossibleIllnessState =
  | { status: "loading" }
  | { status: "ready"; suggestions: PossibleIllnessSuggestion[] }
  | { status: "insufficient" }
  | { status: "unavailable" };

/**
 * Figures 25–27, the three result screens.
 *
 * One component, three tiers: the same structure in green, amber or red, as
 * the storyboards show. The amber and red screens double as a referral slip —
 * "show this screen to a health worker" — which is why the matched symptoms
 * appear at the top, where a health worker can read them at a glance.
 */
export function ResultScreen(props: {
  t: Translator;
  language: LanguageCode;
  onLanguage: (language: LanguageCode) => void;
  result: TriageResult;
  chips: string[];
  facilities: Facility[];
  barangayId: number | null;
  /** The patient's own details from this phone (Profile.tsx), shown on a referral. */
  patient?: { name?: string; age?: number; phone?: string; barangay?: string };
  /** Nothing the patient typed was recognised, so this is the RHU fail-safe. */
  unrecognised?: boolean;
  /** Present only in the local demo build; never changes the triage result. */
  possibleIllness?: PossibleIllnessState;
  /** Absent when no tip applies, so the button never leads to an empty page. */
  onTips?: () => void;
  onAgain: () => void;
}) {
  const tier = props.result.tier;
  const number = emergencyNumber(props.facilities, props.barangayId);
  const facility = tier === "home" ? undefined : nearestFacility(props.facilities, props.barangayId);

  return (
    <div className={`result result-${tier}`}>
      <div className="result-head">
        <div className="top-row result-top">
          <LanguagePill t={props.t} language={props.language} onChange={props.onLanguage} />
          <OfflineBadge t={props.t} />
        </div>
        <div className="result-hero">
          <p className="result-kicker">{props.t("yourResult")}</p>
          <div className="result-mark" aria-hidden="true">
            <Icon name={MARK[tier]} size={38} />
          </div>
          <h1 className="result-verdict">{props.t(VERDICT[tier])}</h1>

          {/* Where this result sits on the three tiers, the same scale the home
              page explains. */}
          <ol className="result-scale" aria-label={props.t("urgencyLevel")}>
            {SCALE.map((step) => (
              <li
                key={step.tier}
                className={step.tier === tier ? "is-current" : undefined}
                aria-current={step.tier === tier ? "step" : undefined}
              >
                <i aria-hidden="true" />
                {props.t(step.label)}
              </li>
            ))}
          </ol>

          {props.chips.length > 0 && (
            <div className="result-based">
              <p className="result-based-label">{props.t("basedOn")}</p>
              <div className="result-chips">
                {props.chips.map((chip) => (
                  <span className="result-chip" key={chip}>
                    {chip}
                  </span>
                ))}
              </div>
            </div>
          )}
        </div>
      </div>

      <div className="result-sheet">
        <h2 className="result-sheet-title">{props.t("whatToDoNow")}</h2>
        <section className="result-card result-advice-card">
          <span className="result-card-icon" aria-hidden="true">
            <Icon name={MARK[tier]} size={24} />
          </span>
          <div>
            <p className="result-card-kicker">{props.t(TIER_LABEL[tier])}</p>
            <p className="result-advice">{props.t(ADVICE[tier])}</p>
          </div>
        </section>
        {props.unrecognised && <p className="banner banner-warn">{props.t("failSafeUnrecognised")}</p>}

        {tier !== "home" && (
          <p className="referral">
            <Icon name="clinic" size={20} />
            {props.t("showToHealthWorker")}
          </p>
        )}

        {tier !== "home" && (props.patient?.name || props.patient?.phone) && (
          <section className="result-card result-patient" aria-label={props.t("patientSlipTitle")}>
            <p className="result-card-kicker">{props.t("patientSlipTitle")}</p>
            <dl className="result-patient-list">
              {props.patient.name && (
                <div>
                  <dt>{props.t("nameLabel")}</dt>
                  <dd>{props.patient.name}</dd>
                </div>
              )}
              {props.patient.age !== undefined && (
                <div>
                  <dt>{props.t("ageLabel")}</dt>
                  <dd>{props.patient.age}</dd>
                </div>
              )}
              {props.patient.phone && (
                <div>
                  <dt>{props.t("phoneLabel")}</dt>
                  <dd>{props.patient.phone}</dd>
                </div>
              )}
              {props.patient.barangay && (
                <div>
                  <dt>{props.t("barangayLabel")}</dt>
                  <dd>{props.patient.barangay}</dd>
                </div>
              )}
            </dl>
          </section>
        )}

        {facility && (
          <section className="result-card result-facility" aria-label={props.t("nearestFacility")}>
            <span className="result-facility-icon" aria-hidden="true">
              <Icon name="mapPin" size={20} />
            </span>
            <div>
              <p className="result-card-kicker">{props.t("nearestFacility")}</p>
              <strong>{facility.name}</strong>
              {facility.address && <span>{facility.address}</span>}
              {facility.operatingHours && <span>{facility.operatingHours}</span>}
            </div>
          </section>
        )}

        <div className="push stack result-actions">
          {/* Also on the RHU fail-safe for unrecognised words: a patient who cannot
              describe their symptoms may be too unwell or confused to type them. */}
          {(tier === "emergency" || props.unrecognised) && (
            <a className="btn btn-danger btn-link" href={`tel:${number}`}>
              <Icon name="phone" size={20} />
              {props.t("callForHelp")} · {number}
            </a>
          )}
          {props.onTips && (
            <button className="btn" onClick={props.onTips}>
              <Icon name="info" size={20} />
              {props.t("viewHealthTips")}
            </button>
          )}
          <button className="btn btn-outline" onClick={props.onAgain}>
            {props.t("checkAgain")}
          </button>
        </div>

        {props.possibleIllness && (
          <section className="possible-illness" aria-label={props.t("possibleIllnessTitle")}>
            <div className="possible-illness-head">
              <span className="possible-illness-icon" aria-hidden="true">
                <Icon name="search" size={20} />
              </span>
              <h2>{props.t("possibleIllnessTitle")}</h2>
              <span className="possible-illness-ai" aria-hidden="true">AI</span>
            </div>
            <p>{props.t("possibleIllnessWarning")}</p>
            {props.possibleIllness.status === "loading" && <p role="status">{props.t("possibleIllnessLoading")}</p>}
            {props.possibleIllness.status === "unavailable" && <p>{props.t("possibleIllnessUnavailable")}</p>}
            {props.possibleIllness.status === "insufficient" && <p>{props.t("possibleIllnessInsufficient")}</p>}
            {props.possibleIllness.status === "ready" && (
              <ul>
                {props.possibleIllness.suggestions.map((item) => (
                  <li key={item.label}>
                    <span className="possible-illness-label">{item.label}</span>
                    <span className="possible-illness-percent">{item.aiPercent}%</span>
                    <span className="possible-illness-bar" aria-hidden="true">
                      <i style={{ width: `${Math.max(2, Math.min(100, item.aiPercent))}%` }} />
                    </span>
                    <span className="possible-illness-match">
                      {props.t("possibleIllnessMatch", { matched: item.matchedCount, total: item.symptomCount })}
                    </span>
                  </li>
                ))}
              </ul>
            )}
          </section>
        )}

        <div className="result-foot">
          <p className="disclaimer disclaimer-flush">
            <Icon name="info" size={16} />
            {props.t("longDisclaimer")}
          </p>
          {props.result.matchedRuleCode && (
            <p className="result-rule">{props.t("matchedRule", { code: props.result.matchedRuleCode })}</p>
          )}
        </div>
      </div>
    </div>
  );
}

const TIER_LABEL: Record<Tier, CopyKey> = {
  home: "tierHomeShort",
  rhu: "tierRhuShort",
  emergency: "tierEmergencyShort",
};

const SCALE = (["home", "rhu", "emergency"] as const).map((tier) => ({ tier, label: TIER_LABEL[tier] }));

/** The patient's own barangay RHU first, then any RHU in the city. */
function nearestFacility(facilities: Facility[], barangayId: number | null): Facility | undefined {
  const rhus = facilities.filter((f) => f.type === "rhu");
  return rhus.find((f) => barangayId !== null && f.barangayId === barangayId) ?? rhus[0];
}

/** Figure 28, Health Tips — tier-specific guidance as scannable cards. */
export function TipsScreen(props: {
  t: Translator;
  language: LanguageCode;
  onLanguage: (language: LanguageCode) => void;
  tips: HealthTip[];
  tier: Tier;
  onBack: () => void;
}) {
  return (
    <div className="screen">
      <div className="top-row">
        <button className="icon-btn icon-btn-round" onClick={props.onBack} aria-label={props.t("back")}>
          <Icon name="chevronLeft" size={18} />
        </button>
        <div className="row-inline">
          <LanguagePill t={props.t} language={props.language} onChange={props.onLanguage} />
          <OfflineBadge t={props.t} />
        </div>
      </div>

      <h1 className="title">
        {props.t("healthTips")}
      </h1>

      <div className="list">
        {props.tips.length === 0 && <p className="banner">{props.t("noTips")}</p>}
        {props.tips.map((tip, index) => (
          <div className="tip" key={`${tip.title}-${index}`}>
            <span className="tip-mark" aria-hidden="true">
              <Icon name="info" size={20} />
            </span>
            <div className="tip-body">
              <strong>{tip.title}</strong>
              {tip.body}
            </div>
          </div>
        ))}
      </div>

      {props.tier !== "home" && <p className="referral">{props.t("showToHealthWorker")}</p>}
      <p className="disclaimer">{props.t("longDisclaimer")}</p>
    </div>
  );
}
