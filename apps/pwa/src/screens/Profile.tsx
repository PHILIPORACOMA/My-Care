import { useId, useState, type ReactNode } from "react";
import type { CopyKey, Translator } from "../i18n";
import { Icon } from "./Icon";

export type Profile = {
  fullName?: string | null;
  birthDate?: string | null;
  phone?: string | null;
  ageBand?: string | null;
  gender?: string | null;
  economicGroup?: string | null;
};

/**
 * "Your details": name, birthday, mobile number, barangay and the optional
 * demographic categories.
 *
 * Privacy split: name, birthday and phone number are kept in this phone's
 * storage and shown only on the patient's own referral result. What leaves
 * the phone is unchanged: an age RANGE (worked out from the birthday when one
 * is given), gender, economic group and barangay, never the name, the exact
 * birthday or the number (triage.ts buildSession).
 */
export function ProfileScreen(props: {
  t: Translator;
  initial: Profile;
  barangay?: { name: string; city?: string };
  onChangeBarangay?: () => void;
  onBack?: () => void;
  onContinue: (profile: Profile) => void;
}) {
  const { t } = props;
  const [fullName, setFullName] = useState(props.initial.fullName ?? "");
  const [birthDate, setBirthDate] = useState(props.initial.birthDate ?? "");
  const [phone, setPhone] = useState(props.initial.phone ? localPhone(props.initial.phone) : "");
  const [pickedBand, setPickedBand] = useState(props.initial.ageBand ?? "");
  const [gender, setGender] = useState(props.initial.gender ?? "");
  const [economicGroup, setEconomicGroup] = useState(props.initial.economicGroup ?? "");
  const [showErrors, setShowErrors] = useState(false);
  const ids = { name: useId(), birthday: useId(), phone: useId(), phoneNote: useId() };

  const today = manilaToday();
  const age = birthDate ? ageOn(birthDate, today) : null;
  const birthdayBad = birthDate !== "" && (age === null || age > 120);
  const under18 = age !== null && age < 18;
  const derivedBand = age !== null && !under18 && !birthdayBad ? bandForAge(age) : null;
  const ageBand = derivedBand ?? (birthDate ? "" : pickedBand);
  const normalisedPhone = normalisePhone(phone);
  const phoneBad = phone.trim() !== "" && normalisedPhone === null;

  function save() {
    if (phoneBad || birthdayBad || under18) {
      setShowErrors(true);
      return;
    }
    props.onContinue({
      fullName: fullName.trim() || null,
      birthDate: birthDate && !birthdayBad ? birthDate : null,
      phone: normalisedPhone || null,
      ageBand: ageBand || null,
      gender: gender || null,
      economicGroup: economicGroup || null,
    });
  }

  return (
    <div className="screen screen-input screen-profile">
      <header className="input-hero profile-hero">
        <div className="input-hero-inner">
          <div className="top-row">
            {props.onBack ? (
              <button className="icon-btn" onClick={props.onBack} aria-label={t("back")}>
                <Icon name="chevronLeft" size={18} />
              </button>
            ) : (
              <span />
            )}
          </div>
          <div className="profile-hero-head">
            <span className="profile-avatar" aria-hidden="true">
              {fullName.trim() ? initials(fullName) : <Icon name="user" size={28} />}
            </span>
            <div>
              <p className="result-kicker">{t("profileKicker")}</p>
              <h1 className="title">{t("profileTitle")}</h1>
            </div>
          </div>
          <p className="input-hero-lead">{t("profileIntro")}</p>
        </div>
      </header>

      <div className="profile-body">
        <p className="profile-privacy">
          <Icon name="lock" size={18} />
          <span>
            <strong>{t("profilePrivacyTitle")}</strong> {t("profilePrivacy")}
          </span>
        </p>

        <Section icon="user" title={t("aboutYou")}>
          <label className="profile-field" htmlFor={ids.name}>
            <span>{t("nameLabel")}</span>
            <input
              id={ids.name}
              className="profile-input"
              type="text"
              autoComplete="name"
              placeholder={t("namePlaceholder")}
              value={fullName}
              maxLength={80}
              onChange={(e) => setFullName(e.target.value)}
            />
          </label>
          <label className="profile-field" htmlFor={ids.birthday}>
            <span>{t("birthdayLabel")}</span>
            <input
              id={ids.birthday}
              className="profile-input"
              type="date"
              autoComplete="bday"
              min="1900-01-01"
              max={today}
              value={birthDate}
              aria-invalid={showErrors && birthdayBad ? true : undefined}
              onChange={(e) => setBirthDate(e.target.value)}
            />
          </label>
          {derivedBand && (
            <p className="profile-age" role="status">
              <Icon name="check" size={16} />
              {t("ageReadout", { age: age ?? 0, band: derivedBand.replace("-", "–") })}
            </p>
          )}
          {under18 && <p className="banner banner-warn">{t("profileUnder18")}</p>}
          {showErrors && birthdayBad && <p className="profile-error" role="alert">{t("birthdayInvalid")}</p>}
          {!birthDate && (
            <Choices
              legend={t("ageBandLabel")}
              hint={t("ageBandHint")}
              name="ageBand"
              value={pickedBand}
              onChange={setPickedBand}
              t={t}
              options={[
                ["18-29", "18–29"],
                ["30-44", "30–44"],
                ["45-59", "45–59"],
                ["60+", "60+"],
              ]}
            />
          )}
        </Section>

        <Section icon="phone" title={t("contactTitle")}>
          <div className="profile-field">
            <label htmlFor={ids.phone}>{t("phoneLabel")}</label>
            <span className={`profile-phone${showErrors && phoneBad ? " is-invalid" : ""}`}>
              <span className="profile-phone-prefix" aria-hidden="true">
                <Icon name="phone" size={18} />
              </span>
              <input
                id={ids.phone}
                className="profile-input"
                type="tel"
                inputMode="tel"
                autoComplete="tel-national"
                placeholder="0917 123 4567"
                value={phone}
                maxLength={16}
                aria-invalid={showErrors && phoneBad ? true : undefined}
                aria-describedby={ids.phoneNote}
                onChange={(e) => setPhone(e.target.value)}
              />
            </span>
          </div>
          <p id={ids.phoneNote} className={showErrors && phoneBad ? "profile-error" : "profile-hint"} role={showErrors && phoneBad ? "alert" : undefined}>
            {showErrors && phoneBad ? t("phoneInvalid") : t("phoneHint")}
          </p>
        </Section>

        {props.barangay && (
          <Section icon="mapPin" title={t("whereYouLive")}>
            <div className="profile-place">
              <span>
                <strong>{props.barangay.name}</strong>
                {props.barangay.city && <span className="profile-hint">{props.barangay.city}</span>}
              </span>
              {props.onChangeBarangay && (
                <button type="button" className="btn btn-outline btn-small" onClick={props.onChangeBarangay}>
                  {t("changeBarangay")}
                </button>
              )}
            </div>
          </Section>
        )}

        <Section icon="info" title={t("backgroundTitle")}>
          <Choices
            legend={t("genderLabel")}
            name="gender"
            value={gender}
            onChange={setGender}
            t={t}
            options={[
              ["female", t("female")],
              ["male", t("male")],
              ["self_described", t("selfDescribed")],
            ]}
          />
          <Choices
            legend={t("economicLabel")}
            name="economicGroup"
            value={economicGroup}
            onChange={setEconomicGroup}
            t={t}
            options={[
              ["low", t("lowIncome")],
              ["middle", t("middleIncome")],
              ["high", t("highIncome")],
            ]}
          />
        </Section>
      </div>

      <div className="input-footer profile-footer">
        <div className="input-footer-inner">
          <button className="btn" onClick={save}>
            <Icon name="check" size={18} />
            {t("saveDetails")}
          </button>
        </div>
      </div>
    </div>
  );
}

function Section(props: { icon: "user" | "phone" | "mapPin" | "info"; title: string; children: ReactNode }) {
  return (
    <section className="profile-card" aria-label={props.title}>
      <h2 className="profile-card-title">
        <span className="profile-card-icon" aria-hidden="true">
          <Icon name={props.icon} size={18} />
        </span>
        {props.title}
      </h2>
      {props.children}
    </section>
  );
}

/** A radio group drawn as chips, with "Prefer not to say" always first. */
function Choices(props: {
  legend: string;
  hint?: string;
  name: string;
  value: string;
  onChange: (value: string) => void;
  options: [string, string][];
  t: (key: CopyKey) => string;
}) {
  const all: [string, string][] = [["", props.t("preferNotToSay")], ...props.options];
  return (
    <fieldset className="profile-choices">
      <legend>{props.legend}</legend>
      {props.hint && <p className="profile-hint">{props.hint}</p>}
      <div className="profile-chip-row">
        {all.map(([value, label]) => (
          <label key={value || "none"} className="profile-chip">
            <input type="radio" name={props.name} value={value} checked={props.value === value} onChange={() => props.onChange(value)} />
            <span>{label}</span>
          </label>
        ))}
      </div>
    </fieldset>
  );
}

function initials(name: string): string {
  const parts = name.trim().split(/\s+/);
  return ((parts[0]?.[0] ?? "") + (parts.length > 1 ? (parts[parts.length - 1]?.[0] ?? "") : "")).toUpperCase();
}

function manilaToday(): string {
  return new Date().toLocaleDateString("en-CA", { timeZone: "Asia/Manila" });
}

/** Whole years from a YYYY-MM-DD birthday to `today`; null for a future or malformed date. */
export function ageOn(birthDate: string, today: string): number | null {
  const b = /^(\d{4})-(\d{2})-(\d{2})$/.exec(birthDate);
  const n = /^(\d{4})-(\d{2})-(\d{2})$/.exec(today);
  if (!b || !n) return null;
  const [by, bm, bd] = [Number(b[1]), Number(b[2]), Number(b[3])];
  const [ny, nm, nd] = [Number(n[1]), Number(n[2]), Number(n[3])];
  let age = ny - by;
  if (nm < bm || (nm === bm && nd < bd)) age -= 1;
  return age < 0 ? null : age;
}

/** The reporting age range for an adult; null under 18 (the app is for adults). */
export function bandForAge(age: number): string | null {
  if (age < 18) return null;
  if (age < 30) return "18-29";
  if (age < 45) return "30-44";
  if (age < 60) return "45-59";
  return "60+";
}

/**
 * A Philippine mobile number as "+63 9XX XXX XXXX". Accepts 09XXXXXXXXX,
 * 9XXXXXXXXX, 639XXXXXXXXX and +639XXXXXXXXX with spaces or dashes; returns
 * "" for an empty field and null for anything else.
 */
export function normalisePhone(input: string): string | null {
  const digits = input.replace(/[\s\-().]/g, "").replace(/^\+/, "");
  if (digits === "") return "";
  const local = /^(?:63|0)?(9\d{9})$/.exec(digits)?.[1];
  if (!local) return null;
  return `+63 ${local.slice(0, 3)} ${local.slice(3, 6)} ${local.slice(6)}`;
}

/** "+63 917 123 4567" back to "0917 123 4567" for editing. */
function localPhone(stored: string): string {
  return stored.replace(/^\+63\s?/, "0");
}
