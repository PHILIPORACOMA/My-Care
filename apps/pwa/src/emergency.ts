import type { Facility } from "./storage";

/**
 * The national emergency number, used only when no facility has been loaded.
 * Facility numbers come from the City Health Office's own list
 * (`mycare:facilities:import`); 911 is the documented fallback so the button
 * is never dead.
 */
export const NATIONAL_EMERGENCY = "911";

/** The number the emergency buttons call, on the home screen and the emergency result (Figure 27). */
export function emergencyNumber(facilities: Facility[], barangayId: number | null): string {
  const withNumber = facilities.filter((f) => f.contactNumber);
  // No confirmed barangay yet means no local match: fall through to the
  // city-wide numbers, and to 911 - an emergency screen is never withheld.
  const local = barangayId === null ? [] : withNumber.filter((f) => f.barangayId === barangayId);
  const pick =
    local.find((f) => f.type === "emergency_hotline") ??
    withNumber.find((f) => f.type === "emergency_hotline") ??
    local.find((f) => f.type === "rhu") ??
    withNumber.find((f) => f.type === "rhu") ??
    local[0] ??
    withNumber[0];

  return pick?.contactNumber ?? NATIONAL_EMERGENCY;
}
