import { ApiError } from "@mycare/api-client";
import { Banner, Button, Card, PageHeader, TextField } from "@mycare/ui";
import { useState, type FormEvent } from "react";
import { api } from "../api";
import { useAuth } from "../auth";

/**
 * My account: the signed-in super-admin's own details, and their password.
 *
 * Not a manuscript figure. USER (Table 17) holds only an email, a password,
 * a role and a barangay, so there is nothing else to show or edit. The email
 * and role are read-only: changing them is not something an account does to
 * itself. Sub-admins have no equivalent in the portal; a super-admin sets and
 * resets their passwords from User management (Figure 38).
 */
export function AccountPage() {
  const { user } = useAuth();
  const [current, setCurrent] = useState("");
  const [next, setNext] = useState("");
  const [repeat, setRepeat] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<Error>();
  const [notice, setNotice] = useState<string>();

  const mismatch = repeat !== "" && repeat !== next ? "The two new passwords do not match." : undefined;
  const fieldError = (field: string) => (error instanceof ApiError ? error.fieldError(field) : undefined);

  async function submit(event: FormEvent) {
    event.preventDefault();
    if (next !== repeat) return;
    setBusy(true);
    setError(undefined);
    setNotice(undefined);
    try {
      const { message } = await api.console.changeMyPassword(current, next);
      setNotice(message);
      setCurrent("");
      setNext("");
      setRepeat("");
    } catch (e) {
      setError(e as Error);
    } finally {
      setBusy(false);
    }
  }

  return (
    <>
      <PageHeader title="My account" subtitle="The account you are signed in with." />
      <div className="mc-stack">
        <Card title="Account">
          <dl className="mc-account-details">
            <dt>Email</dt>
            <dd>{user?.email}</dd>
            <dt>Role</dt>
            <dd>Super-admin</dd>
          </dl>
        </Card>

        <Card title="Change password">
          <form className="mc-stack" onSubmit={(e) => void submit(e)} noValidate>
            {notice && <Banner tone="success">{notice}</Banner>}
            {error && !(error instanceof ApiError && error.status === 422) && <Banner tone="danger">{error.message}</Banner>}
            <TextField
              label="Current password"
              type="password"
              autoComplete="current-password"
              value={current}
              onChange={(e) => setCurrent(e.target.value)}
              error={fieldError("currentPassword")}
            />
            <TextField
              label="New password"
              type="password"
              autoComplete="new-password"
              value={next}
              onChange={(e) => setNext(e.target.value)}
              error={fieldError("password")}
              hint="At least 12 characters, with letters and numbers. Must differ from your current password."
            />
            <TextField
              label="Repeat new password"
              type="password"
              autoComplete="new-password"
              value={repeat}
              onChange={(e) => setRepeat(e.target.value)}
              error={mismatch}
            />
            <p className="mc-muted">Any other browser signed in to this account will be signed out. This one stays signed in.</p>
            <div>
              <Button type="submit" busy={busy} disabled={!current || !next || next !== repeat}>
                Change password
              </Button>
            </div>
          </form>
        </Card>
      </div>
    </>
  );
}
