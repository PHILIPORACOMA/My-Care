// @vitest-environment jsdom
import { render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { DICTIONARIES, translatorFor } from "./i18n";
import type { RulesetBundle } from "@mycare/ruleset";

/*
 * Update notices: "a new version is ready" and "your guidance was updated".
 * Notice only. Nothing asks the patient to clear data, and nothing deletes any.
 */

const emptyBundle = (versionLabel: string) => ({
  versionLabel,
  symptomCodes: [],
  lexiconTerms: [],
  severityThresholds: [],
  clarificationQuestions: [],
  rules: [],
  healthTips: [],
}) as unknown as RulesetBundle;

async function freshModules() {
  vi.resetModules();
  const storage = await import("./storage");
  await storage.clearEverything();
  await storage.writePrefs({ device: { id: 7, token: "prefix.secret", barangayId: 1 } });
  const sync = await import("./sync");
  const updates = await import("./updates");
  return { storage, sync, updates };
}

function serverPublishes(versionLabel: string) {
  vi.stubGlobal(
    "fetch",
    async () =>
      new Response(
        JSON.stringify({ versionLabel, publishedAt: null, bundle: emptyBundle(versionLabel) }),
        { status: 200 }
      )
  );
}

afterEach(() => vi.unstubAllGlobals());

describe("telling the patient the guidance changed", () => {
  it("flags a newer ruleset that replaced the cached one", async () => {
    const { storage, sync, updates } = await freshModules();
    await storage.writePrefs({
      bundle: { versionLabel: "v9", publishedAt: null, fetchedAt: "2020-01-01T00:00:00.000Z", bundle: emptyBundle("v9") },
    });
    serverPublishes("v10");

    await sync.refreshBundle(true);

    let seen = false;
    updates.onUpdateState((s) => (seen = s.rulesUpdated))();
    expect(seen).toBe(true);
    expect((await storage.readPrefs()).bundle?.versionLabel).toBe("v10");
  });

  it("stays quiet when the published version is the one already held", async () => {
    const { storage, sync, updates } = await freshModules();
    await storage.writePrefs({
      bundle: { versionLabel: "v9", publishedAt: null, fetchedAt: "2020-01-01T00:00:00.000Z", bundle: emptyBundle("v9") },
    });
    serverPublishes("v9");

    await sync.refreshBundle(true);

    let seen = true;
    updates.onUpdateState((s) => (seen = s.rulesUpdated))();
    expect(seen).toBe(false);
  });

  it("stays quiet on the very first download: that is setup, not an update", async () => {
    const { sync, updates } = await freshModules();
    serverPublishes("v1");

    await sync.refreshBundle(true);

    let seen = true;
    updates.onUpdateState((s) => (seen = s.rulesUpdated))();
    expect(seen).toBe(false);
  });

  it("never touches the checks waiting to send", async () => {
    const { storage, sync } = await freshModules();
    await storage.writePrefs({
      bundle: { versionLabel: "v9", publishedAt: null, fetchedAt: "2020-01-01T00:00:00.000Z", bundle: emptyBundle("v9") },
    });
    await sync.recordSession({
      client_session_uuid: "kept-1",
      barangay_id: 1,
      ruleset_version_label: "v9",
      matched_rule_code: "R-001",
      language: "ceb",
      started_at: "2026-09-18T01:00:00.000Z",
      completed_at: "2026-09-18T01:01:00.000Z",
      symptoms: [],
      clarification_answers: [],
    });
    serverPublishes("v10");
    // Offline for the upload, online for the rules: the queue must survive both.
    const real = globalThis.fetch;
    vi.stubGlobal("fetch", async (url: string, init?: RequestInit) => {
      if (String(url).includes("/sync/batches")) throw new TypeError("offline");
      return real(url, init);
    });

    await sync.refreshBundle(true);

    expect(await storage.queueLength()).toBe(1);
  });
});

describe("the update state", () => {
  it("applies a new version only when the patient accepts", async () => {
    const { updates } = await freshModules();
    const apply = vi.fn();
    const states: boolean[] = [];
    updates.onUpdateState((s) => states.push(s.appReady));

    updates.appUpdateReady(apply);
    expect(apply).not.toHaveBeenCalled();

    updates.acceptAppUpdate();
    expect(apply).toHaveBeenCalledTimes(1);
    expect(states.at(-1)).toBe(false);
  });

  it("does not apply it on Later, and does not ask again this session", async () => {
    const { updates } = await freshModules();
    const apply = vi.fn();
    let ready = false;
    updates.onUpdateState((s) => (ready = s.appReady));

    updates.appUpdateReady(apply);
    updates.postponeAppUpdate();

    expect(apply).not.toHaveBeenCalled();
    expect(ready).toBe(false);
  });
});

describe("the notice", () => {
  const notice = async () => (await import("./screens/UpdateNotice")).UpdateNotice;
  const noop = () => undefined;

  it("renders nothing when there is nothing to say", async () => {
    const UpdateNotice = await notice();
    const { container } = render(
      <UpdateNotice t={translatorFor("en")} appReady={false} rulesUpdated={false}
        onUpdateNow={noop} onLater={noop} onDismissRules={noop} />
    );
    expect(container).toBeEmptyDOMElement();
  });

  it.each(["en", "tl", "ceb"] as const)("offers Update now and Later in %s", async (language) => {
    const UpdateNotice = await notice();
    const t = translatorFor(language);
    const onUpdateNow = vi.fn();
    const onLater = vi.fn();
    const user = userEvent.setup();
    render(
      <UpdateNotice t={t} appReady rulesUpdated={false}
        onUpdateNow={onUpdateNow} onLater={onLater} onDismissRules={noop} />
    );

    expect(screen.getByRole("dialog", { name: t("updateAppTitle") })).toBeInTheDocument();
    await user.click(screen.getByRole("button", { name: t("updateNow") }));
    await user.click(screen.getByRole("button", { name: t("updateLater") }));
    expect(onUpdateNow).toHaveBeenCalledTimes(1);
    expect(onLater).toHaveBeenCalledTimes(1);
  });

  it.each(["en", "tl", "ceb"] as const)("says the guidance was updated, with one OK, in %s", async (language) => {
    const UpdateNotice = await notice();
    const t = translatorFor(language);
    const onDismissRules = vi.fn();
    const user = userEvent.setup();
    render(
      <UpdateNotice t={t} appReady={false} rulesUpdated
        onUpdateNow={noop} onLater={noop} onDismissRules={onDismissRules} />
    );

    expect(screen.getByRole("dialog", { name: t("rulesUpdatedTitle") })).toBeInTheDocument();
    expect(screen.getAllByRole("button")).toHaveLength(1);
    await user.click(screen.getByRole("button", { name: t("noticeOk") }));
    expect(onDismissRules).toHaveBeenCalledTimes(1);
  });

  it("puts the new-version question before the guidance notice when both are due", async () => {
    const UpdateNotice = await notice();
    const t = translatorFor("en");
    render(
      <UpdateNotice t={t} appReady rulesUpdated
        onUpdateNow={noop} onLater={noop} onDismissRules={noop} />
    );
    expect(screen.getByRole("dialog", { name: t("updateAppTitle") })).toBeInTheDocument();
    expect(screen.queryByText(t("rulesUpdatedTitle"))).not.toBeInTheDocument();
  });

  it("never asks the patient to clear or delete data, in any language", () => {
    const keys = ["updateAppTitle", "updateAppBody", "updateNow", "updateLater", "rulesUpdatedTitle", "noticeOk"] as const;
    for (const language of ["en", "tl", "ceb"] as const) {
      for (const key of keys) {
        expect(DICTIONARIES[language][key]).not.toMatch(/start over|burahin|papason|clear data|delete data/i);
      }
    }
    // The guidance notice may say "no need to clear", which is the opposite.
    expect(DICTIONARIES.en.rulesUpdatedBody).toMatch(/do not need to clear/);
  });
});

describe("on the Home screen only", () => {
  beforeEach(() => {
    vi.resetModules();
    vi.stubGlobal("fetch", async () => new Response(JSON.stringify({}), { status: 503 }));
  });

  it("shows the new-version notice on Home and applies it on Update now", async () => {
    const storage = await import("./storage");
    await storage.clearEverything();
    await storage.writePrefs({
      language: "en",
      ageConfirmed: true,
      barangay: { id: 1, name: "Valladolid", city: "Carcar City" },
      device: { id: 7, token: "prefix.secret", barangayId: 1 },
    });
    const { App } = await import("./App");
    const updates = await import("./updates");
    const user = userEvent.setup();
    render(<App />);
    expect(await screen.findByText(/How are you feeling today\?/)).toBeInTheDocument();

    const apply = vi.fn();
    updates.appUpdateReady(apply);

    const dialog = await screen.findByRole("dialog", { name: "A new version is ready" });
    expect(dialog).toBeInTheDocument();
    await user.click(screen.getByRole("button", { name: "Update now" }));
    expect(apply).toHaveBeenCalledTimes(1);
    await waitFor(() => expect(screen.queryByRole("dialog")).not.toBeInTheDocument());
  });

  it("holds the notice back while a check is in progress", async () => {
    const storage = await import("./storage");
    await storage.clearEverything();
    await storage.writePrefs({
      language: "en",
      ageConfirmed: true,
      barangay: { id: 1, name: "Valladolid", city: "Carcar City" },
      device: { id: 7, token: "prefix.secret", barangayId: 1 },
      bundle: { versionLabel: "v9", publishedAt: null, fetchedAt: new Date().toISOString(), bundle: emptyBundle("v9") },
    });
    const { App } = await import("./App");
    const updates = await import("./updates");
    const user = userEvent.setup();
    render(<App />);
    await screen.findByText(/How are you feeling today\?/);

    await user.click(screen.getByRole("button", { name: /Check symptoms/ }));
    updates.rulesWereUpdated();

    // Mid-check: nothing interrupts it.
    expect(screen.queryByRole("dialog")).not.toBeInTheDocument();
  });
});
