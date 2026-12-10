import { AppShell, Button, CareMark, Spinner, type NavItem } from "@mycare/ui";
import { NavLink, Navigate, Route, Routes } from "react-router-dom";
import { useAuth } from "./auth";
import { DashboardPage } from "./pages/DashboardPage";
import { EmergencyNumbersPage } from "./pages/EmergencyNumbersPage";
import { LoginPage } from "./pages/LoginPage";
import { MapPage } from "./pages/MapPage";
import { ReportsPage } from "./pages/ReportsPage";
import { SyncStatusPage } from "./pages/SyncStatusPage";
import { TrendsPage } from "./pages/TrendsPage";

const NAV: NavItem[] = [
  { to: "/", label: "Dashboard", icon: "dashboard" },
  { to: "/trends", label: "Trends & surveillance", icon: "trends" },
  { to: "/sync", label: "Sync & status", icon: "sync" },
  { to: "/reports", label: "Data & reports", icon: "reports" },
  { to: "/map", label: "Aggregate map", icon: "map" },
  { to: "/emergency-numbers", label: "Emergency numbers", icon: "phone" },
];

export function App() {
  const { user, checking, logout } = useAuth();

  if (checking) {
    return (
      <div className="mc-center-page">
        <Spinner label="Checking your session" />
      </div>
    );
  }

  if (!user) {
    return <LoginPage />;
  }

  return (
    <AppShell
      brand="My Care"
      subtitle="Health worker portal"
      mark={<CareMark size={30} stroke="var(--sidebar-mark-ink)" />}
      sidebar="teal"
      nav={NAV}
      renderLink={(item, content) => (
        <NavLink to={item.to} end={item.to === "/"}>
          {content}
        </NavLink>
      )}
      account={{ name: user.email, detail: user.barangayName ?? "All barangays" }}
      footer={
        <>
          <Button variant="ghost" size="sm" onClick={() => void logout()}>
            Sign out
          </Button>
        </>
      }
    >
      <Routes>
        <Route path="/" element={<DashboardPage />} />
        <Route path="/trends" element={<TrendsPage />} />
        <Route path="/sync" element={<SyncStatusPage />} />
        <Route path="/reports" element={<ReportsPage />} />
        <Route path="/map" element={<MapPage />} />
        <Route path="/emergency-numbers" element={<EmergencyNumbersPage />} />
        <Route path="*" element={<Navigate to="/" replace />} />
      </Routes>
    </AppShell>
  );
}
