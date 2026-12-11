import { fireEvent, render, screen } from "@testing-library/react";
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

it("saves name, birthday and mobile number on the phone and works out the age range", async () => {
  vi.stubEnv("MODE", "demo");
  const { App } = await import("./App");
  const user = userEvent.setup();
  render(<App />);
  await user.click(await screen.findByRole("button", { name: "Settings" }));
  await user.click(screen.getByRole("button", { name: "Edit" }));

  await user.type(screen.getByLabelText("Full name"), "Maria Santos");
  fireEvent.change(screen.getByLabelText("Birthday"), { target: { value: "1990-05-14" } });
  expect(screen.getByRole("status")).toHaveTextContent("30–44");
  expect(screen.queryByRole("group", { name: "Age range" })).not.toBeInTheDocument();
  await user.type(screen.getByLabelText("Mobile number"), "0917-123-4567");
  await user.click(screen.getByRole("radio", { name: "Female" }));
  await user.click(screen.getByRole("radio", { name: "Low income" }));
  await user.click(screen.getByRole("button", { name: "Save details" }));

  const { readPrefs } = await import("./storage");
  expect(await readPrefs()).toMatchObject({
    fullName: "Maria Santos",
    birthDate: "1990-05-14",
    phone: "+63 917 123 4567",
    ageBand: "30-44",
    gender: "female",
    economicGroup: "low",
  });
});

it("lets a patient pick an age range instead of a birthday", async () => {
  vi.stubEnv("MODE", "demo");
  const { App } = await import("./App");
  const user = userEvent.setup();
  render(<App />);
  await user.click(await screen.findByRole("button", { name: "Settings" }));
  await user.click(screen.getByRole("button", { name: "Edit" }));
  await user.click(screen.getByRole("radio", { name: "45–59" }));
  await user.click(screen.getByRole("button", { name: "Save details" }));

  const { readPrefs } = await import("./storage");
  expect(await readPrefs()).toMatchObject({ ageBand: "45-59", fullName: null, phone: null });
});

it("refuses a mobile number that is not a Philippine mobile", async () => {
  vi.stubEnv("MODE", "demo");
  const { App } = await import("./App");
  const user = userEvent.setup();
  render(<App />);
  await user.click(await screen.findByRole("button", { name: "Settings" }));
  await user.click(screen.getByRole("button", { name: "Edit" }));
  await user.type(screen.getByLabelText("Mobile number"), "12345");
  await user.click(screen.getByRole("button", { name: "Save details" }));

  expect(screen.getByRole("alert")).toHaveTextContent("0917 123 4567");
  const { readPrefs } = await import("./storage");
  expect((await readPrefs()).phone).toBeUndefined();
});

it("refuses a birthday for someone under 18", async () => {
  vi.stubEnv("MODE", "demo");
  const { App } = await import("./App");
  const user = userEvent.setup();
  render(<App />);
  await user.click(await screen.findByRole("button", { name: "Settings" }));
  await user.click(screen.getByRole("button", { name: "Edit" }));
  const minorBirthday = new Date();
  minorBirthday.setFullYear(minorBirthday.getFullYear() - 10);
  fireEvent.change(screen.getByLabelText("Birthday"), { target: { value: minorBirthday.toISOString().slice(0, 10) } });
  expect(screen.getByText(/for adults 18 and older/i)).toBeInTheDocument();
  await user.click(screen.getByRole("button", { name: "Save details" }));

  const { readPrefs } = await import("./storage");
  expect((await readPrefs()).birthDate).toBeUndefined();
});

it("normalises numbers and ages", async () => {
  const { normalisePhone, ageOn, bandForAge } = await import("./screens/Profile");
  expect(normalisePhone("09171234567")).toBe("+63 917 123 4567");
  expect(normalisePhone("+63 917 123 4567")).toBe("+63 917 123 4567");
  expect(normalisePhone("917 123 4567")).toBe("+63 917 123 4567");
  expect(normalisePhone("")).toBe("");
  expect(normalisePhone("0817 123 4567")).toBeNull();
  expect(ageOn("2000-12-11", "2026-12-10")).toBe(25);
  expect(ageOn("2000-12-10", "2026-12-10")).toBe(26);
  expect(ageOn("2030-01-01", "2026-12-10")).toBeNull();
  expect(bandForAge(17)).toBeNull();
  expect(bandForAge(60)).toBe("60+");
});
it("keeps demo profile editing out of a normal PWA build", async () => {
  vi.stubEnv("MODE", "production");
  const { App } = await import("./App");
  const user = userEvent.setup();
  render(<App />);
  await user.click(await screen.findByRole("button", { name: "Settings" }));
  expect(screen.queryByRole("button", { name: "Edit" })).not.toBeInTheDocument();
});
