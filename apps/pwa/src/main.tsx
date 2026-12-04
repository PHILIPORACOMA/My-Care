import "./styles.css";
import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import { registerSW } from "virtual:pwa-register";
import { App } from "./App";
import { appUpdateReady } from "./updates";

/*
 * Offline is the point (Table 27: "None required for triage"). The service
 * worker precaches the app shell, the engine, the matcher and the font, so a
 * second visit works with no signal at all.
 *
 * A new build is downloaded in the background, then the patient is told on the
 * Home screen (UpdateNotice). It is not applied the instant it arrives: that
 * would reload the app under someone in the middle of a check. If they tap
 * Later it applies the next time the app is opened. The old build keeps
 * triaging correctly against its cached rules in the meantime.
 */
const updateSW = registerSW({
  immediate: true,
  onNeedRefresh() {
    appUpdateReady(() => void updateSW(true));
  },
});

createRoot(document.getElementById("root")!).render(
  <StrictMode>
    <App />
  </StrictMode>
);
