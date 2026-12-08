import { beforeEach, expect, it } from "vitest";
import { clearEverything, ensurePatientNumber, readPrefs } from "./storage";

beforeEach(async () => clearEverything());

it("keeps one numeric patient label until Start over", async () => {
  const first = await ensurePatientNumber();
  expect(first).toMatch(/^[1-9][0-9]{15}$/);
  expect(await ensurePatientNumber()).toBe(first);
  expect((await readPrefs()).patientNumber).toBe(first);
  await clearEverything();
  expect((await readPrefs()).patientNumber).toBeUndefined();
});
