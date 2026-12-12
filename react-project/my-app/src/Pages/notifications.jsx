import { useCallback, useEffect, useState } from "react";
import { FiBell, FiCheck, FiCheckCircle, FiChevronLeft, FiChevronRight, FiInbox, FiTrash2 } from "react-icons/fi";
import { apiRequest, getStoredSession, responseMessage, unwrapData } from "../lib/api";
import { EmptyState, Loading, PageHeader } from "../components/PlatformUi";
import "./notifications.scss";

const filters = [["all", "Toutes"], ["unread", "Non lues"], ["read", "Lues"]];

function formatDate(value) {
  if (!value) return "Date inconnue";
  return new Intl.DateTimeFormat("fr-FR", { dateStyle: "medium", timeStyle: "short" }).format(new Date(value));
}

function Notifications() {
  const { token } = getStoredSession();
  const [status, setStatus] = useState("all");
  const [items, setItems] = useState([]);
  const [meta, setMeta] = useState({ current_page: 1, last_page: 1, total: 0 });
  const [unreadCount, setUnreadCount] = useState(0);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);

  const load = useCallback(async (page = 1) => {
    if (!token) { setLoading(false); return; }
    setLoading(true);
    setError("");
    try {
      const [listResponse, countResponse] = await Promise.all([
        apiRequest(`/notifications?status=${status}&per_page=15&page=${page}`, { token }),
        apiRequest("/notifications/unread-count", { token }),
      ]);
      const payload = await responseMessage(listResponse, "Impossible de charger les notifications.");
      const countPayload = await responseMessage(countResponse, "Impossible de charger le compteur.");
      setItems(Array.isArray(payload?.data) ? payload.data : []);
      setMeta(payload?.meta || { current_page: page, last_page: 1, total: 0 });
      setUnreadCount(Number(unwrapData(countPayload)?.count || 0));
    } catch (requestError) { setError(requestError.message); }
    finally { setLoading(false); }
  }, [status, token]);

  useEffect(() => { load(1); }, [load]);

  useEffect(() => {
    const refreshOnArrival = () => load(1);
    window.addEventListener("presence-notification-received", refreshOnArrival);
    return () => window.removeEventListener("presence-notification-received", refreshOnArrival);
  }, [load]);

  const mutate = async (path, method = "PATCH") => {
    setBusy(true);
    setError("");
    try {
      const response = await apiRequest(path, { method, token });
      await responseMessage(response, "Impossible de mettre à jour les notifications.");
      window.dispatchEvent(new Event("presence-notifications-updated"));
      await load(meta.current_page);
    } catch (requestError) { setError(requestError.message); }
    finally { setBusy(false); }
  };

  return (
    <main className="platform-page notifications-page">
      <PageHeader eyebrow="Suivi des présences" title="Notifications" description="Recevez les alertes concernant les présences, les absences et les justificatifs." />
      {error && <div className="platform-notice platform-notice--error" role="alert">{error}</div>}
      <section className="notification-inbox platform-card" aria-label="Boîte de réception">
        <div className="notification-toolbar">
          <div className="notification-summary"><span className="notification-bell"><FiBell /></span><div><strong>{unreadCount} non lue{unreadCount > 1 ? "s" : ""}</strong><small>{meta.total} notification{meta.total > 1 ? "s" : ""} au total</small></div></div>
          <div className="notification-actions">
            <button className="platform-button platform-button--secondary platform-button--small" type="button" disabled={busy || unreadCount === 0} onClick={() => mutate("/notifications/read-all")}><FiCheck /> Tout marquer comme lu</button>
            <button className="platform-button platform-button--danger platform-button--small" type="button" disabled={busy || meta.total === 0} onClick={() => window.confirm("Supprimer toutes vos notifications ?") && mutate("/notifications", "DELETE")}><FiTrash2 /> Tout supprimer</button>
          </div>
        </div>
        <div className="notification-filter-row" role="tablist" aria-label="Filtrer les notifications">
          {filters.map(([key, label]) => <button key={key} type="button" role="tab" aria-selected={status === key} className={status === key ? "active" : ""} onClick={() => setStatus(key)}>{label}{key === "unread" && unreadCount > 0 ? <span>{unreadCount}</span> : null}</button>)}
        </div>
        {loading ? <Loading label="Chargement des notifications…" /> : items.length === 0 ? <EmptyState title="Aucune notification">Les nouvelles informations de votre établissement apparaîtront ici.</EmptyState> : (
          <div className="notification-list">
            {items.map((item) => {
              const data = item.data || {};
              const roleLabels = { direction: "Direction", teacher: "Enseignant", parent: "Parent", student: "Élève", admin: "Administration" };
              const context = [
                data.user?.name && `Compte : ${data.user.name}`,
                data.user?.role && roleLabels[data.user.role] ? `Rôle : ${roleLabels[data.user.role]}` : null,
                data.student?.name && `Élève : ${data.student.name}`,
                data.student?.student_number && `Matricule : ${data.student.student_number}`,
                data.parent?.name && `Parent : ${data.parent.name}`,
                data.course?.name && `Cours : ${data.course.name}`,
                data.previous_class?.name && `Ancienne classe : ${data.previous_class.name}`,
                data.school_class?.name && `Classe : ${data.school_class.name}`,
                data.relationship && `Lien : ${data.relationship}`,
                data.is_primary_contact && "Contact principal",
                data.actor?.name && `Par ${data.actor.name}`,
                data.attendance_session?.date && `Date : ${data.attendance_session.date}`,
              ].filter(Boolean);
              return <article key={item.id} className={`notification-item ${item.is_read ? "is-read" : "is-unread"}`}>
                <span className="notification-item-icon"><FiBell /></span>
                <button className="notification-item-content" type="button" onClick={() => !item.is_read && mutate(`/notifications/${item.id}/read`)} aria-label={`${data.title || "Notification"}${item.is_read ? "" : " — marquer comme lue"}`}><div className="notification-item-heading"><h2>{data.title || "Information de l’établissement"}</h2>{!item.is_read && <span className="notification-unread-dot" aria-label="Non lue" />}</div>
                  <p> {data.message || "Une nouvelle information est disponible dans votre espace."}</p>
                  {context.length > 0 && <small className="notification-context">{context.join(" · ")}</small>}
                  {data.consecutive_absence_alert && <span className="notification-alert">Absences répétées : {data.consecutive_absences}</span>}
                  <time dateTime={item.created_at}>{formatDate(item.created_at)}</time>
                </button>
                <div className="notification-item-actions">
                  {item.is_read ? <button type="button" aria-label="Marquer comme non lue" title="Marquer comme non lue" disabled={busy} onClick={() => mutate(`/notifications/${item.id}/unread`)}><FiInbox /></button> : <button type="button" aria-label="Marquer comme lue" title="Marquer comme lue" disabled={busy} onClick={() => mutate(`/notifications/${item.id}/read`)}><FiCheckCircle /></button>}
                  <button type="button" aria-label="Supprimer" title="Supprimer" disabled={busy} onClick={() => mutate(`/notifications/${item.id}`, "DELETE")}><FiTrash2 /></button>
                </div>
              </article>;
            })}
          </div>
        )}
        {meta.last_page > 1 && <div className="notification-pagination"><span>Page {meta.current_page} sur {meta.last_page}</span><div><button type="button" aria-label="Page précédente" disabled={loading || meta.current_page <= 1} onClick={() => load(meta.current_page - 1)}><FiChevronLeft /></button><button type="button" aria-label="Page suivante" disabled={loading || meta.current_page >= meta.last_page} onClick={() => load(meta.current_page + 1)}><FiChevronRight /></button></div></div>}
      </section>
    </main>
  );
}

export default Notifications;
