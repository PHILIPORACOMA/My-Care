import { ApiError } from "@mycare/api-client";
import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { beforeEach, describe, expect, it, vi } from "vitest";

const api = {
  console: {
    changeMyPassword: vi.fn(async () => ({
      message: "Password changed. Any other browser signed in to this account has been signed out.",
    })),
  },
};

vi.mock("../api", () => ({ api }));
vi.mock("../auth", () => ({
  useAuth: () => ({ user: { id: 1, email: "lead@mycare.example", role: "super_admin" } }),
}));

const { AccountPage } = await import("./AccountPage");

async function fill(current: string, next: string, repeat: string) {
  const user = userEvent.setup();
  await user.type(screen.getByLabelText("Current password"), current);
  await user.type(screen.getByLabelText(/^New password/), next);
  await user.type(screen.getByLabelText("Repeat new password"), repeat);
  return user;
}

describe("My account (console)", () => {
  beforeEach(() => vi.clearAllMocks());

  it("shows who is signed in, read-only", () => {
    render(<AccountPage />);

    expect(screen.getByText("lead@mycare.example")).toBeInTheDocument();
    expect(screen.getByText("Super-admin")).toBeInTheDocument();
    expect(screen.queryByRole("textbox", { name: /email/i })).not.toBeInTheDocument();
  });

  it("sends the current and new password, then clears the form", async () => {
    render(<AccountPage />);
    const user = await fill("correct-horse", "a-brand-new-pass-2", "a-brand-new-pass-2");

    await user.click(screen.getByRole("button", { name: "Change password" }));

    expect(api.console.changeMyPassword).toHaveBeenCalledWith("correct-horse", "a-brand-new-pass-2");
    expect(await screen.findByText(/has been signed out/)).toBeInTheDocument();
    expect(screen.getByLabelText("Current password")).toHaveValue("");
  });

  it("sends nothing while the two new passwords differ", async () => {
    render(<AccountPage />);
    await fill("correct-horse", "a-brand-new-pass-2", "a-brand-new-pass-3");

    expect(screen.getByText("The two new passwords do not match.")).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Change password" })).toBeDisabled();
    expect(api.console.changeMyPassword).not.toHaveBeenCalled();
  });

  it("shows the server's reason next to the field it is about", async () => {
    api.console.changeMyPassword.mockRejectedValueOnce(
      new ApiError(422, "Invalid", { currentPassword: ["Your current password is not correct."] })
    );
    render(<AccountPage />);
    const user = await fill("wrong-guess-123", "a-brand-new-pass-2", "a-brand-new-pass-2");

    await user.click(screen.getByRole("button", { name: "Change password" }));

    expect(await screen.findByText("Your current password is not correct.")).toBeInTheDocument();
    // What was typed stays, so it can be corrected.
    expect(screen.getByLabelText(/^New password/)).toHaveValue("a-brand-new-pass-2");
  });

  it("shows a lockout as a banner", async () => {
    api.console.changeMyPassword.mockRejectedValueOnce(new ApiError(429, "Too many attempts. Try again in 60 seconds."));
    render(<AccountPage />);
    const user = await fill("wrong-guess-123", "a-brand-new-pass-2", "a-brand-new-pass-2");

    await user.click(screen.getByRole("button", { name: "Change password" }));

    expect(await screen.findByRole("alert")).toHaveTextContent("Too many attempts");
  });
});
