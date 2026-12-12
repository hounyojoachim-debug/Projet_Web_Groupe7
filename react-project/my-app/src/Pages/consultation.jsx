import { useEffect, useState } from "react";
import { FiDownload, FiFileText } from "react-icons/fi";
import { apiRequest, getStoredSession, responseMessage, unwrapCollection } from "../lib/api";
import { EmptyState, Loading, Notice, PageHeader } from "../components/PlatformUi";
import "./consultation.scss";

function Consultation() {
  const [storedSession] = useState(getStoredSession);
  const { token } = storedSession;
  const [user, setUser] = useState(storedSession.user);
  const [classes, setClasses] = useState([]);
  const [classId, setClassId] = useState("");
  const [from, setFrom] = useState(new Date(new Date().getFullYear(), new Date().getMonth(), 1).toISOString().slice(0, 10));
  const [to, setTo] = useState(new Date().toISOString().slice(0, 10));
  const [loading, setLoading] = useState(Boolean(token));
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");

  useEffect(() => {
    if (!token) return undefined;
    let active = true;
    async function loadClasses() {
      try {
        const userPayload = await responseMessage(await apiRequest("/user", { token }), "Session expirée.");
        const currentUser = userPayload.data || storedSession.user;
        if (active) setUser(currentUser);
        let options;
        if (currentUser.role === "teacher") {
          const schedulePayload = await responseMessage(await apiRequest(`/schedules?teacher_id=${currentUser.id}`, { token }), "Impossible de charger vos classes.");
          const unique = new Map();
          unwrapCollection(schedulePayload).forEach((schedule) => {
            if (schedule.school_class) unique.set(schedule.school_class.id, schedule.school_class);
          });
          options = [...unique.values()];
        } else {
          const classPayload = await responseMessage(await apiRequest("/classes", { token }), "Impossible de charger les classes.");
          options = unwrapCollection(classPayload);
        }
        if (active) {
          setClasses(options);
          setClassId((current) => current || (options[0] ? String(options[0].id) : ""));
        }
      } catch (requestError) {
        if (active) setError(requestError.message);
      } finally {
        if (active) setLoading(false);
      }
    }
    loadClasses();
    return () => { active = false; };
  }, [token, storedSession.user]);

  async function downloadReport(event) {
    event.preventDefault();
    setBusy(true);
    setError("");
    setNotice("");
    try {
      const query = new URLSearchParams({ class_id: classId, from, to });
      const response = await apiRequest(`/reports/attendance?${query}`, { token });
      if (!response.ok) await responseMessage(response, "Impossible de générer le rapport.");
      const blob = await response.blob();
      const url = URL.createObjectURL(blob);
      const link = document.createElement("a");
      link.href = url;
      link.download = `presences-${classId}-${from}-${to}.pdf`;
      document.body.appendChild(link);
      link.click();
      link.remove();
      URL.revokeObjectURL(url);
      setNotice("Le rapport PDF a été téléchargé.");
    } catch (requestError) {
      setError(requestError.message);
    } finally {
      setBusy(false);
    }
  }

  const allowed = ["teacher", "direction", "admin"].includes(user?.role);
  return (
    <main className="platform-page consultation-page">
      <PageHeader eyebrow="Données de présence" title="Rapports de présence" description="Téléchargez le relevé des appels clôturés pour une classe et une période." />
      <Notice type="error">{error}</Notice>
      <Notice type="success">{notice}</Notice>
      {loading ? <Loading label="Chargement des classes…" /> : !allowed ? <Notice type="warning">Les rapports sont réservés aux enseignants et à l’équipe de direction.</Notice> : !classes.length ? <EmptyState title="Aucune classe disponible">Aucune classe associée à votre compte ne peut être utilisée pour un rapport.</EmptyState> : <section className="platform-card consultation-card">
        <div className="consultation-icon"><FiFileText /></div>
        <h2>Exporter un relevé PDF</h2>
        <p>Le document reprend les présences des séances clôturées dans la période choisie.</p>
        <form className="platform-form" onSubmit={downloadReport}>
          <label>Classe<select value={classId} onChange={(event) => setClassId(event.target.value)} required>{classes.map((schoolClass) => <option value={schoolClass.id} key={schoolClass.id}>{schoolClass.name} · {schoolClass.grade}</option>)}</select></label>
          <label>Du<input type="date" value={from} onChange={(event) => setFrom(event.target.value)} required /></label>
          <label>Au<input type="date" min={from} value={to} onChange={(event) => setTo(event.target.value)} required /></label>
          <div className="platform-actions full-width"><button className="platform-button" type="submit" disabled={busy || !classId}><FiDownload />{busy ? "Génération…" : "Télécharger le rapport"}</button></div>
        </form>
      </section>}
    </main>
  );
}

export default Consultation;
