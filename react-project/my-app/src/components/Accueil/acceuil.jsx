import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { FiArrowRight, FiBookOpen, FiCalendar, FiCheckCircle, FiClock, FiFileText } from "react-icons/fi";
import { apiRequest, getStoredSession, responseMessage, unwrapCollection } from "../../lib/api";
import { EmptyState, Loading, PageHeader, StatusBadge } from "../PlatformUi";
import "./acceuil.scss";

function Accueil() {
  const [storedSession] = useState(getStoredSession);
  const { token, user: storedUser } = storedSession;
  const [user, setUser] = useState(storedUser);
  const [sessions, setSessions] = useState([]);
  const [requests, setRequests] = useState([]);
  const [loading, setLoading] = useState(Boolean(token));
  const [error, setError] = useState("");

  useEffect(() => {
    if (!token) return undefined;
    let active = true;

    async function loadDashboard() {
      try {
        const meResponse = await apiRequest("/user", { token });
        const mePayload = await responseMessage(meResponse, "Session expirée.");
        const currentUser = mePayload?.data || storedUser;
        if (!active) return;
        setUser(currentUser);

        const tasks = [];
        if (["teacher", "direction", "admin"].includes(currentUser?.role)) {
          tasks.push(apiRequest("/attendance-sessions?status=open", { token })
            .then((response) => responseMessage(response, "Impossible de récupérer les séances."))
            .then((payload) => active && setSessions(unwrapCollection(payload))));
        }
        if (["student", "parent", "direction"].includes(currentUser?.role)) {
          tasks.push(apiRequest("/absence-requests", { token })
            .then((response) => responseMessage(response, "Impossible de récupérer les demandes."))
            .then((payload) => active && setRequests(unwrapCollection(payload))));
        }
        await Promise.allSettled(tasks);
      } catch (requestError) {
        if (active) setError(requestError.message);
      } finally {
        if (active) setLoading(false);
      }
    }

    loadDashboard();
    return () => { active = false; };
  }, [token, storedUser]);

  const roleLabels = { student: "Élève", parent: "Parent", teacher: "Enseignant", direction: "Direction", admin: "Administration" };

  if (!token) {
    return (
      <main className="platform-page home-page">
        <section className="home-welcome">
          <div className="home-welcome-copy">
            <span className="home-brand"><span className="home-brand-mark">S</span> School Presence</span>
            <h1>La vie scolaire, simplement suivie.</h1>
            <p>Un espace clair pour suivre les cours, les présences et les demandes d’absence de votre établissement.</p>
            <div className="platform-actions">
              <Link className="platform-link-button home-cta-primary" to="/connexion">Se connecter <FiArrowRight /></Link>
              <Link className="platform-link-button platform-link-button--secondary home-cta-secondary" to="/connexion?mode=register">Créer un compte</Link>
            </div>
          </div>
          <div className="home-welcome-art"><FiBookOpen /><span /><span /><span /></div>
        </section>
        <div className="home-feature-grid">
          <Link to="/programme"><FiCalendar /><h2>Programme</h2><p>Retrouvez les cours et les horaires de la classe.</p><span>Voir le programme <FiArrowRight /></span></Link>
          <Link to="/presence"><FiCheckCircle /><h2>Présences</h2><p>Enregistrez ou consultez les présences de cours.</p><span>Accéder aux présences <FiArrowRight /></span></Link>
          <Link to="/demandes"><FiFileText /><h2>Demandes d’absence</h2><p>Déposez et suivez les demandes liées aux absences.</p><span>Suivre une demande <FiArrowRight /></span></Link>
        </div>
      </main>
    );
  }

  return (
    <main className="platform-page home-page">
      <PageHeader eyebrow={roleLabels[user?.role] || "Espace scolaire"} title={`Bonjour ${user?.name?.split(" ")[0] || ""}`} description="Voici les informations utiles de votre espace aujourd’hui." />
      {error && <div className="platform-notice platform-notice--error">{error}</div>}
      {loading ? <Loading label="Préparation de votre espace…" /> : <>
        <div className="home-quick-links">
          <Link to="/programme"><FiCalendar /><span><strong>Programme</strong><small>Consulter les horaires</small></span><FiArrowRight /></Link>
          {user?.role === "student" && <Link to="/presence"><FiCheckCircle /><span><strong>Scanner ma présence</strong><small>Enregistrer le cours en cours</small></span><FiArrowRight /></Link>}
          {user?.role === "teacher" && <Link to="/presence"><FiCheckCircle /><span><strong>Ouvrir une présence</strong><small>Générer un QR code pour la classe</small></span><FiArrowRight /></Link>}
          {user?.role === "direction" && <Link to="/demandes"><FiFileText /><span><strong>Demandes à traiter</strong><small>{requests.filter((item) => item.status === "pending").length} en attente</small></span><FiArrowRight /></Link>}
          {(["student", "parent"].includes(user?.role)) && <Link to="/demandes"><FiFileText /><span><strong>Demandes d’absence</strong><small>Créer ou suivre une demande</small></span><FiArrowRight /></Link>}
          {(["teacher", "direction", "admin"].includes(user?.role)) && <Link to="/consultation"><FiBookOpen /><span><strong>Rapports de présence</strong><small>Exporter une période en PDF</small></span><FiArrowRight /></Link>}
        </div>

        {sessions.length > 0 && <section className="home-section">
          <div className="home-section-heading"><div><span className="platform-eyebrow">En direct</span><h2>Séances ouvertes</h2></div><Link to="/presence">Gérer les présences <FiArrowRight /></Link></div>
          <div className="home-session-list">{sessions.slice(0, 4).map((session) => <article className="home-session" key={session.id}><FiClock /><div><strong>{session.schedule?.course?.name || "Cours"}</strong><small>{session.schedule?.school_class?.name || "Classe"} · {session.session_date}</small></div><StatusBadge status={session.status} /></article>)}</div>
        </section>}

        {requests.length > 0 && <section className="home-section">
          <div className="home-section-heading"><div><span className="platform-eyebrow">Suivi</span><h2>Demandes récentes</h2></div><Link to="/demandes">Tout voir <FiArrowRight /></Link></div>
          <div className="home-request-list">{requests.slice(0, 4).map((request) => <article key={request.id}><div><strong>{request.student?.first_name ? `${request.student.first_name} ${request.student.last_name}` : request.type}</strong><small>{request.created_at?.slice(0, 10)} · {request.type}</small></div><StatusBadge status={request.status} /></article>)}</div>
        </section>}

        {user?.role === "parent" && requests.length === 0 && <section className="platform-card"><EmptyState title="Aucune demande récente">Les demandes d’absence de vos enfants apparaîtront ici.</EmptyState></section>}
      </>}
    </main>
  );
}

export default Accueil;
