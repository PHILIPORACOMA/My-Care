import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { afterEach, beforeEach, expect, it, vi } from "vitest";

beforeEach(async () => {
  vi.resetModules();
  const storage = await import("./storage");
  await storage.clearEverything();
  await storage.writePrefs({
    language: "en",
    ageConfirmed: true,
    barangay: { id: 1, name: "Valladolid", city: "Carcar City" },
  });
  vi.stubGlobal("fetch", async () => new Response("{}", { status: 503 }));
});

afterEach(() => {
  vi.unstubAllGlobals();
  vi.unstubAllEnvs();
});

it("lets demo patients set demographic categories without collecting a name", async () => {
  vi.stubEnv("MODE", "demo");
  const { App } = await import("./App");
  const user = userEvent.setup();
  render(<App />);
  await user.click(await screen.findByRole("button", { name: "Settings" }));
  await user.click(screen.getByRole("button", { name: "Edit" }));
  await user.selectOptions(screen.getByLabelText("Age range"), "30-44");
  await user.selectOptions(screen.getByLabelText("Gender"), "female");
  await user.selectOptions(screen.getByLabelText("Self-described economic group"), "low");
  await user.click(screen.getByRole("button", { name: "Continue" }));

  const { readPrefs } = await import("./storage");
  expect(await readPrefs()).toMatchObject({ ageBand: "30-44", gender: "female", economicGroup: "low" });
});

it("keeps demo profile editing out of a normal PWA build", async () => {
  vi.stubEnv("MODE", "production");
  const { App } = await import("./App");
  const user = userEvent.setup();
  render(<App />);
  await user.click(await screen.findByRole("button", { name: "Settings" }));
  expect(screen.queryByRole("button", { name: "Edit" })).not.toBeInTheDocument();
});
