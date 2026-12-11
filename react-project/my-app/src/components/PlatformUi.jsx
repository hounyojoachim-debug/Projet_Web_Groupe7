import "./platform-ui.scss";

export function PageHeader({ eyebrow, title, description, action }) {
  return (
    <header className="platform-header">
      <div>
        {eyebrow && <span className="platform-eyebrow">{eyebrow}</span>}
        <h1>{title}</h1>
        {description && <p>{description}</p>}
      </div>
      {action && <div className="platform-header-action">{action}</div>}
    </header>
  );
}

export function Notice({ children, type = "info" }) {
  if (!children) return null;
  return <div className={`platform-notice platform-notice--${type}`} role={type === "error" ? "alert" : "status"}>{children}</div>;
}

export function Loading({ label = "Chargement…" }) {
  return <div className="platform-loading"><span className="platform-spinner" />{label}</div>;
}

export function EmptyState({ title, children }) {
  return <div className="platform-empty"><strong>{title}</strong>{children && <p>{children}</p>}</div>;
}

export function StatusBadge({ status }) {
  const labels = {
    pending: "En attente",
    approved: "Acceptée",
    rejected: "Refusée",
    present: "Présent",
    absent: "Absent",
    late: "En retard",
    excused: "Justifié",
    open: "En cours",
    closed: "Clôturée",
  };
  return <span className={`platform-badge platform-badge--${status}`}>{labels[status] || status || "—"}</span>;
}
