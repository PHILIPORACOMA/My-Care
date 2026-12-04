/**
 * Update notices: "a new version is ready" and "your guidance was updated".
 *
 * Notice only. Nothing here asks the patient to clear data, and nothing here
 * deletes any. A downloaded ruleset replaces the cached one by itself, and an
 * app update leaves the phone's storage alone, so there is nothing to clear.
 * Telling patients to clear data would risk the checks still waiting to send,
 * which are the surveillance records (CLAUDE.md, sync is idempotent and the
 * queue is never dropped).
 *
 * The notices are shown on the Home screen only, so one never interrupts a
 * check in progress.
 *
 * State is in memory. A notice missed because the app was closed is not shown
 * again: the update itself still happened, and only the courtesy is lost.
 */

export interface UpdateState {
  /** A new app version is downloaded and waiting for the patient to accept it. */
  appReady: boolean;
  /** A newer ruleset (rules and lexicon) was just downloaded and is in use. */
  rulesUpdated: boolean;
}

type Listener = (state: UpdateState) => void;

let state: UpdateState = { appReady: false, rulesUpdated: false };
let applyAppUpdate: (() => void) | null = null;
const listeners = new Set<Listener>();

function emit(changes: Partial<UpdateState>): void {
  state = { ...state, ...changes };
  listeners.forEach((listener) => listener(state));
}

export function onUpdateState(listener: Listener): () => void {
  listeners.add(listener);
  listener(state);
  return () => listeners.delete(listener);
}

/** The service worker has a new version waiting. `apply` activates it and reloads. */
export function appUpdateReady(apply: () => void): void {
  applyAppUpdate = apply;
  emit({ appReady: true });
}

/** The patient tapped "Update now". */
export function acceptAppUpdate(): void {
  emit({ appReady: false });
  applyAppUpdate?.();
}

/** The patient tapped "Later". The new version still applies when the app is next opened. */
export function postponeAppUpdate(): void {
  emit({ appReady: false });
}

export function rulesWereUpdated(): void {
  emit({ rulesUpdated: true });
}

export function dismissRulesNotice(): void {
  emit({ rulesUpdated: false });
}
