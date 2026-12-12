import { useCallback, useEffect, useState } from 'react';
import "./Navbar.scss";
import { NavLink, useLocation, useNavigate } from "react-router-dom";
import { FiMenu, FiX } from "react-icons/fi";
import { apiRequest, AUTH_TOKEN_KEY, AUTH_USER_KEY, getStoredSession, responseMessage, unwrapData } from "../../lib/api";
const Navbar = () => {
  const navigate = useNavigate();
  const location = useLocation();
  const [session, setSession] = useState(getStoredSession);
  const [mobileOpen, setMobileOpen] = useState(false);
  const [unreadCount, setUnreadCount] = useState(0);

  const refreshCount = useCallback(async () => {
    if (!session.token) { setUnreadCount(0); return; }
    try {
      const response = await apiRequest("/notifications/unread-count", { token: session.token });
      const payload = await responseMessage(response, "Impossible de charger les notifications.");
      setUnreadCount(Number(unwrapData(payload)?.count || 0));
    } catch { /* Keep navigation available when notifications are temporarily offline. */ }
  }, [session.token]);

  useEffect(() => {
    const refreshSession = () => setSession(getStoredSession());
    window.addEventListener("presence-session-updated", refreshSession);
    return () => window.removeEventListener("presence-session-updated", refreshSession);
  }, []);

  useEffect(() => {
    refreshCount();
    const update = () => refreshCount();
    window.addEventListener("presence-notifications-updated", update);
    window.addEventListener("presence-notification-received", update);
    return () => {
      window.removeEventListener("presence-notifications-updated", update);
      window.removeEventListener("presence-notification-received", update);
    };
  }, [refreshCount, location.pathname]);

  async function signOut() {
    if (!window.confirm("Êtes-vous sûr de vouloir vous déconnecter ?")) return;
    if (session.token) await apiRequest("/logout", { method: "POST", token: session.token }).catch(() => null);
    localStorage.removeItem(AUTH_TOKEN_KEY);
    localStorage.removeItem(AUTH_USER_KEY);
    setSession({ token: null, user: null });
    navigate("/connexion", { replace: true });
  }

  const links = [
    ["/accueil", "Accueil", null],
    ["/programme", "Emploi du temps", null],
    ["/profil", "Mon compte", null],
    ["/presence", "Présences", ["teacher", "student", "direction"]],
    ["/demandes", "Absences", ["student", "parent", "direction"]],
    ["/notifications", "Notifications", null],
    ["/consultation", "Rapports", ["teacher", "direction", "admin"]],
    ["/administration", "Administration", ["direction", "admin"]],
  ];

  const visibleLinks = links.filter(([, , roles]) => !roles || roles.includes(session.user?.role));

  return( <header className="navbar">
    <div className="laptop">
        <NavLink to="/accueil" className="Logo">
            <span className="navbar-logo-mark">S</span>School Presence
        </NavLink>
        <button className="navbar-menu-toggle" type="button" aria-label={mobileOpen ? "Fermer le menu" : "Ouvrir le menu"} aria-expanded={mobileOpen} onClick={() => setMobileOpen((open) => !open)}>{mobileOpen ? <FiX /> : <FiMenu />}</button>
        <div className={`navigation ${mobileOpen ? "is-open" : ""}`}>
            <ul className="links-conteneur">
                {visibleLinks.map(([to, label]) => <li key={to}><NavLink to={to} className="link" onClick={() => setMobileOpen(false)}>{label}{to === "/notifications" && unreadCount > 0 ? <span className="navbar-notification-count">{unreadCount > 99 ? "99+" : unreadCount}</span> : null}</NavLink></li>)}
            </ul>
        </div>
        <div className={`navbar-account ${mobileOpen ? "is-open" : ""}`}>
          {session.user ? <><span>{session.user.name} · #{session.user.id}</span><button type="button" onClick={signOut}>Déconnexion</button></> : <NavLink className="navbar-login" to="/connexion">Connexion</NavLink>}
        </div>
  </div>
    </header>
  );
};

export default Navbar
