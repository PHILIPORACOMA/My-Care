import { useState } from "react";
import type { Translator } from "../i18n";

type Profile = { ageBand?: string | null; gender?: string | null; economicGroup?: string | null };

/** Optional demographic categories for staff aggregates. No name or birthday. */
export function ProfileScreen(props: { t: Translator; initial: Profile; onContinue: (profile: Profile) => void }) {
  const [ageBand, setAgeBand] = useState(props.initial.ageBand ?? "");
  const [gender, setGender] = useState(props.initial.gender ?? "");
  const [economicGroup, setEconomicGroup] = useState(props.initial.economicGroup ?? "");

  return (
    <div className="screen screen-profile">
      <div className="grow stack">
        <h1 className="title">{props.t("profileTitle")}</h1>
        <p className="subtitle">{props.t("profileIntro")}</p>
        <label>{props.t("ageBandLabel")}
          <select value={ageBand} onChange={(event) => setAgeBand(event.target.value)}>
            <option value="">{props.t("preferNotToSay")}</option>
            <option value="18-29">18–29</option><option value="30-44">30–44</option>
            <option value="45-59">45–59</option><option value="60+">60+</option>
          </select>
        </label>
        <label>{props.t("genderLabel")}
          <select value={gender} onChange={(event) => setGender(event.target.value)}>
            <option value="">{props.t("preferNotToSay")}</option>
            <option value="female">{props.t("female")}</option>
            <option value="male">{props.t("male")}</option>
            <option value="self_described">{props.t("selfDescribed")}</option>
          </select>
        </label>
        <label>{props.t("economicLabel")}
          <select value={economicGroup} onChange={(event) => setEconomicGroup(event.target.value)}>
            <option value="">{props.t("preferNotToSay")}</option>
            <option value="low">{props.t("lowIncome")}</option>
            <option value="middle">{props.t("middleIncome")}</option>
            <option value="high">{props.t("highIncome")}</option>
          </select>
        </label>
      </div>
      <button className="btn" onClick={() => props.onContinue({ ageBand: ageBand || null, gender: gender || null, economicGroup: economicGroup || null })}>
        {props.t("continue")}
      </button>
    </div>
  );
}
