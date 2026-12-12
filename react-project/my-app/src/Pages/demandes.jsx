import { useCallback, useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { FiCheck, FiExternalLink, FiX } from "react-icons/fi";
import { apiRequest, getStoredSession, responseMessage, unwrapCollection } from "../lib/api";
import { EmptyState, Loading, Notice, PageHeader, StatusBadge } from "../components/PlatformUi";
import "./demandes.scss";

const REQUEST_TYPES = [
  ["permission", "Demande de permission"],
  ["justification", "Justification d’absence"],
  ["dispute", "Contestation d’absence"],
];

function Demandes() {
  const [storedSession] = useState(getStoredSession);
  const { token } = storedSession;
  const [user, setUser] = useState(storedSession.user);
  const [requests, setRequests] = useState([]);
  const [loading, setLoading] = useState(Boolean(token));
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const [form, setForm] = useState({ student_id: "", attendance_id: "", type: "justification", start_date: "", end_date: "", reason: "" });
  const [document, setDocument] = useState(null);
  const [reviewComment, setReviewComment] = useState("");
  const [statusFilter, setStatusFilter] = useState("all");

  const loadData = useCallback(async () => {
    if (!token) return;
    setLoading(true);
    setError("");
    try {
      const [userResponse, requestResponse] = await Promise.all([
        apiRequest("/user", { token }),
        apiRequest("/absence-requests", { token }),
      ]);
      const userPayload = await responseMessage(userResponse, "Session expirée.");
      const requestPayload = await responseMessage(requestResponse, "Impossible de charger les demandes.");
      const currentUser = userPayload.data || storedSession.user;
      setUser(currentUser);
      const records = unwrapCollection(requestPayload);
      setRequests(records);
      if (currentUser.role === "student" && currentUser.student_profile?.id) {
        setForm((previous) => ({ ...previous, student_id: String(currentUser.student_profile.id) }));
      } else if (currentUser.role === "parent" && currentUser.children?.length === 1) {
        setForm((previous) => ({ ...previous, student_id: String(currentUser.children[0].id) }));
      }
    } catch (requestError) {
      setError(requestError.message);
    } finally {
      setLoading(false);
    }
  }, [token, storedSession.user]);

  useEffect(() => { loadData(); }, [loadData]);

  async function submitRequest(event) {
    event.preventDefault();
    setBusy(true);
    setError("");
    setNotice("");
    try {
      const data = new FormData();
      data.set("student_id", form.student_id);
      if (form.attendance_id) data.set("attendance_id", form.attendance_id);
      data.set("type", form.type);
      if (form.start_date) data.set("start_date", form.start_date);
      if (form.end_date) data.set("end_date", form.end_date);
      data.set("reason", form.reason);
      if (document) data.set("document", document);
      const response = await apiRequest("/absence-requests", { method: "POST", token, body: data });
      const payload = await responseMessage(response, "Impossible d’envoyer la demande.");
      setNotice(payload.message || "Demande envoyée.");
      setForm((previous) => ({ ...previous, attendance_id: "", reason: "", start_date: "", end_date: "" }));
      setDocument(null);
      await loadData();
    } catch (requestError) {
      setError(requestError.message);
    } finally {
      setBusy(false);
    }
  }

  async function openDocument(request) {
    setError("");
    try {
      const response = await apiRequest(`/absence-requests/${request.id}/document`, { token });
      if (!response.ok) {
        const payload = await response.json().catch(() => null);
        throw new Error(payload?.message || "Impossible d’ouvrir le justificatif.");
      }
      const blob = await response.blob();
      const objectUrl = URL.createObjectURL(blob);
      const opened = window.open(objectUrl, "_blank", "noopener");
      if (!opened) {
        const link = document.createElement("a");
        link.href = objectUrl;
        link.download = `justificatif-${request.id}`;
        link.click();
      }
      window.setTimeout(() => URL.revokeObjectURL(objectUrl), 60_000);
    } catch (requestError) {
      setError(requestError.message);
    }
  }

  async function reviewRequest(request, status) {
    setBusy(true);
    setError("");
    setNotice("");
    try {
      const response = await apiRequest(`/absence-requests/${request.id}/review`, {
        method: "PATCH",
        token,
        body: JSON.stringify({ status, review_comment: reviewComment || null }),
      });
      const payload = await responseMessage(response, "Impossible d’enregistrer la décision.");
      setNotice(payload.message || "Décision enregistrée.");
      setReviewComment("");
      await loadData();
    } catch (requestError) {
      setError(requestError.message);
    } finally {
      setBusy(false);
    }
  }

  if (!token) return <main className="platform-page"><PageHeader eyebrow="Justificatifs" title="Demandes d’absence" description="Connectez-vous pour signaler une absence ou suivre le traitement d’un justificatif." /><div className="platform-actions"><Link className="platform-link-button" to="/connexion">Se connecter</Link><Link className="platform-link-button platform-link-button--secondary" to="/connexion?mode=register">Créer un compte</Link></div></main>;

  const isDirection = user?.role === "direction";
  const canCreate = ["student", "parent"].includes(user?.role);
  const studentOptions = user?.role === "student" ? [user.student_profile].filter(Boolean) : user?.children || [];
  const visibleRequests = statusFilter === "all" ? requests : requests.filter((request) => request.status === statusFilter);

  return (
    <main className="platform-page demandes-page">
      <PageHeader eyebrow="Justificatifs d’absence" title={isDirection ? "Demandes à traiter" : "Demandes d’absence"} description={isDirection ? "Vérifiez les motifs et justificatifs, puis acceptez ou refusez chaque demande." : "Signalez une absence et consultez la décision de l’établissement."} />
      <Notice type="error">{error}</Notice>
      <Notice type="success">{notice}</Notice>
      {loading ? <Loading label="Chargement des demandes…" /> : <>
        {canCreate && <section className="platform-card demandes-create">
          <h2>Nouvelle demande</h2>
          {!studentOptions.length && <Notice type="warning">Aucun profil élève n’est associé à votre compte. Demandez à l’établissement de l’associer avant d’envoyer une demande.</Notice>}
          {studentOptions.length > 0 && <form className="platform-form" onSubmit={submitRequest}>
            {user.role === "parent" && <label>Enfant<select value={form.student_id} onChange={(event) => setForm({ ...form, student_id: event.target.value })} required><option value="">Choisir un enfant</option>{studentOptions.map((student) => <option value={student.id} key={student.id}>{student.first_name} {student.last_name} · {student.school_class?.name || "Classe non précisée"}</option>)}</select></label>}
            {user.role === "student" && <label>Élève<input value={`${user.student_profile?.first_name || user.name} ${user.student_profile?.last_name || ""}`} readOnly /></label>}
            <label>Type de demande<select value={form.type} onChange={(event) => setForm({ ...form, type: event.target.value })}>{REQUEST_TYPES.map(([value, label]) => <option value={value} key={value}>{label}</option>)}</select></label>
            <label>Date de début<input type="date" value={form.start_date} onChange={(event) => setForm({ ...form, start_date: event.target.value })} /></label>
            <label>Date de fin<input type="date" min={form.start_date || undefined} disabled={!form.start_date} required={Boolean(form.start_date)} value={form.end_date} onChange={(event) => setForm({ ...form, end_date: event.target.value })} /></label>
            <label>Présence concernée · ID facultatif<input type="number" min="1" value={form.attendance_id} onChange={(event) => setForm({ ...form, attendance_id: event.target.value })} placeholder="Ex. 24" /></label>
            <label className="full-width">Motif<textarea minLength="5" value={form.reason} onChange={(event) => setForm({ ...form, reason: event.target.value })} placeholder="Expliquez votre demande…" required /></label>
            <label className="full-width">Justificatif · PDF, JPG ou PNG (4 Mo max)<input type="file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" onChange={(event) => setDocument(event.target.files?.[0] || null)} /></label>
            <div className="platform-actions full-width"><button className="platform-button" type="submit" disabled={busy}>{busy ? "Envoi…" : "Envoyer la demande"}</button></div>
          </form>}
        </section>}

        {isDirection && <section className="platform-card demandes-review-card">
          <h2>Demandes reçues</h2>
          <div className="platform-filter-row"><select aria-label="Filtrer par statut" value={statusFilter} onChange={(event) => setStatusFilter(event.target.value)}><option value="all">Tous les statuts</option><option value="pending">En attente</option><option value="approved">Acceptées</option><option value="rejected">Refusées</option></select></div>
          {!visibleRequests.length ? <EmptyState title="Aucune demande">Les nouvelles demandes apparaîtront dans cette liste.</EmptyState> : <div className="demandes-list">{visibleRequests.map((request) => <article className="demande-item" key={request.id}>
            <div className="demande-top"><div><span className="demande-type">{REQUEST_TYPES.find(([value]) => value === request.type)?.[1] || request.type}</span><h3>{request.student?.first_name} {request.student?.last_name}</h3><small>Soumise par {request.requester?.name || "—"} · {request.created_at?.slice(0, 10)}</small></div><StatusBadge status={request.status} /></div>
            <p>{request.reason}</p>
            <div className="demande-meta"><span>{request.start_date || "Date non précisée"}{request.end_date && request.end_date !== request.start_date ? ` au ${request.end_date}` : ""}</span>{request.document_url && <button type="button" onClick={() => openDocument(request)}>Voir le justificatif <FiExternalLink /></button>}</div>
            {request.status === "pending" && <div className="demande-review"><input aria-label="Commentaire de décision" value={reviewComment} onChange={(event) => setReviewComment(event.target.value)} placeholder="Commentaire facultatif" /><button className="platform-button platform-button--small" disabled={busy} onClick={() => reviewRequest(request, "approved")}><FiCheck />Accepter</button><button className="platform-button platform-button--danger platform-button--small" disabled={busy} onClick={() => reviewRequest(request, "rejected")}><FiX />Refuser</button></div>}
            {request.review_comment && <div className="demande-review-comment">Décision : {request.review_comment}</div>}
          </article>)}</div>}
        </section>}

        {!isDirection && <section className="platform-card demandes-history">
          <div className="demandes-history-heading"><h2>Historique</h2><span>{requests.length} demande{requests.length > 1 ? "s" : ""}</span></div>
          {!requests.length ? <EmptyState title="Pas encore de demande">Les demandes que vous envoyez seront suivies ici.</EmptyState> : <div className="demandes-list">{requests.map((request) => <article className="demande-item" key={request.id}>
            <div className="demande-top"><div><span className="demande-type">{REQUEST_TYPES.find(([value]) => value === request.type)?.[1] || request.type}</span><h3>{request.student?.first_name} {request.student?.last_name}</h3><small>{request.created_at?.slice(0, 10)}</small></div><StatusBadge status={request.status} /></div>
            <p>{request.reason}</p>
            <div className="demande-meta"><span>{request.start_date || "Date non précisée"}{request.end_date && request.end_date !== request.start_date ? ` au ${request.end_date}` : ""}</span>{request.document_url && <button type="button" onClick={() => openDocument(request)}>Voir le justificatif <FiExternalLink /></button>}</div>
            {request.review_comment && <div className="demande-review-comment">Réponse de l’établissement : {request.review_comment}</div>}
          </article>)}</div>}
        </section>}

        {!canCreate && !isDirection && <Notice type="warning">Votre rôle ne permet pas de déposer ou de traiter des demandes d’absence.</Notice>}
      </>}
    </main>
  );
}

export default Demandes;
