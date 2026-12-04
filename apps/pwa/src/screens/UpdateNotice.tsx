import type { Translator } from "../i18n";

/**
 * Notice only. It tells the patient something changed and never asks them to
 * clear or delete data (see updates.ts for why). Shown on the Home screen, so
 * it cannot interrupt a check in progress.
 *
 * A new app version outranks a ruleset update: reloading for the new version
 * is the thing that needs a decision; the ruleset notice is only information.
 */
export function UpdateNotice(props: {
  t: Translator;
  appReady: boolean;
  rulesUpdated: boolean;
  onUpdateNow: () => void;
  onLater: () => void;
  onDismissRules: () => void;
}) {
  if (!props.appReady && !props.rulesUpdated) return null;
  const { t } = props;

  return (
    <div className="notice-backdrop">
      <div className="notice-card" role="dialog" aria-modal="true" aria-labelledby="notice-title">
        {props.appReady ? (
          <>
            <h2 id="notice-title" className="notice-title">
              {t("updateAppTitle")}
            </h2>
            <p>{t("updateAppBody")}</p>
            <div className="notice-actions">
              <button className="btn" onClick={props.onUpdateNow}>
                {t("updateNow")}
              </button>
              <button className="btn btn-outline" onClick={props.onLater}>
                {t("updateLater")}
              </button>
            </div>
          </>
        ) : (
          <>
            <h2 id="notice-title" className="notice-title">
              {t("rulesUpdatedTitle")}
            </h2>
            <p>{t("rulesUpdatedBody")}</p>
            <div className="notice-actions">
              <button className="btn" onClick={props.onDismissRules}>
                {t("noticeOk")}
              </button>
            </div>
          </>
        )}
      </div>
    </div>
  );
}
