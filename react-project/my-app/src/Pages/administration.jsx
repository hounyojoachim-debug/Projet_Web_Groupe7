import { useCallback, useEffect, useMemo, useState } from "react";
import { FiEdit2, FiPlus, FiRefreshCw, FiTrash2, FiX } from "react-icons/fi";
import { apiRequest, getStoredSession, responseMessage, unwrapCollection } from "../lib/api";
import { EmptyState, Loading, Notice, PageHeader } from "../components/PlatformUi";
import "./administration.scss";

const BASE_TABS = [
  { key: "academic-years", label: "Années scolaires", title: "Années scolaires", fields: [
    { name: "name", label: "Nom", required: true }, { name: "starts_on", label: "Début", type: "date", required: true },
    { name: "ends_on", label: "Fin", type: "date", required: true }, { name: "is_current", label: "Année en cours", type: "checkbox" },
  ] },
  { key: "classes", label: "Classes", title: "Classes", fields: [
    { name: "academic_year_id", label: "Année scolaire", type: "select", option: "years", required: true },
    { name: "name", label: "Nom de la classe", required: true }, { name: "level", label: "Cycle", type: "select", options: [["primary", "Primaire"], ["secondary", "Secondaire"]], required: true },
    { name: "grade", label: "Niveau", required: true }, { name: "track", label: "Filière" }, { name: "description", label: "Description", type: "textarea", full: true },
  ] },
  { key: "courses", label: "Matières", title: "Matières", fields: [
    { name: "code", label: "Code", required: true }, { name: "name", label: "Nom", required: true }, { name: "category", label: "Catégorie", type: "select", options: [["general", "Générale"], ["technique", "Technique"]] },
    { name: "coefficient", label: "Coefficient", type: "number", step: "0.1", min: "0.5" }, { name: "description", label: "Description", type: "textarea", full: true }, { name: "is_active", label: "Matière active", type: "checkbox" },
  ] },
  { key: "students", label: "Élèves", title: "Élèves", fields: [
    { name: "user_id", label: "Compte élève associé", type: "select", option: "student_accounts", hint: "Facultatif : associe un compte élève créé lors de l’inscription." },
    { name: "school_class_id", label: "Classe", type: "select", option: "classes", required: true }, { name: "student_number", label: "Matricule", required: true },
    { name: "first_name", label: "Prénom", required: true }, { name: "last_name", label: "Nom", required: true }, { name: "date_of_birth", label: "Date de naissance", type: "date" },
    { name: "gender", label: "Genre", type: "select", options: [["masculin", "Masculin"], ["feminin", "Féminin"]] }, { name: "enrollment_date", label: "Date d’inscription", type: "date" }, { name: "is_active", label: "Élève actif", type: "checkbox" },
  ] },
  { key: "schedules", label: "Emplois du temps", title: "Emplois du temps", fields: [
    { name: "academic_year_id", label: "Année scolaire", type: "select", option: "years", required: true }, { name: "school_class_id", label: "Classe", type: "select", option: "classes", required: true },
    { name: "course_id", label: "Matière", type: "select", option: "courses", required: true }, { name: "teacher_id", label: "Enseignant", type: "select", option: "teachers", required: true },
    { name: "day_of_week", label: "Jour", type: "select", options: [["1", "Lundi"], ["2", "Mardi"], ["3", "Mercredi"], ["4", "Jeudi"], ["5", "Vendredi"], ["6", "Samedi"], ["7", "Dimanche"]], required: true },
    { name: "starts_at", label: "Début", type: "time", required: true }, { name: "ends_at", label: "Fin", type: "time", required: true }, { name: "room", label: "Salle" }, { name: "is_active", label: "Créneau actif", type: "checkbox" },
  ] },
  { key: "parent-students", label: "Liens parent-élève", title: "Liens parent-élève", fields: [
    { name: "parent_id", label: "Compte parent", type: "select", option: "parents", required: true }, { name: "student_id", label: "Élève", type: "select", option: "students", required: true },
    { name: "relationship", label: "Lien avec l’élève" }, { name: "is_primary_contact", label: "Contact principal", type: "checkbox" },
  ] },
  { key: "accounts", label: "Comptes utilisateurs", title: "Créer un compte équipe", fields: [
    { name: "name", label: "Nom complet", required: true }, { name: "email", label: "Adresse e-mail", type: "email", required: true }, { name: "phone", label: "Téléphone" },
    { name: "role", label: "Rôle", type: "select", options: [], required: true }, { name: "password", label: "Mot de passe", type: "password", required: true }, { name: "password_confirmation", label: "Confirmer le mot de passe", type: "password", required: true },
  ] },
];

const ENDPOINTS = { "academic-years": "academic-years", classes: "classes", courses: "courses", students: "students", schedules: "schedules", "parent-students": "parent-students", accounts: "admin/users" };

function blankForm(key, role = "") {
  return {
    ...(key === "courses" ? { category: "general", is_active: true } : {}),
    ...(key === "students" ? { is_active: true } : {}),
    ...(key === "schedules" ? { day_of_week: "1", is_active: true } : {}),
    ...(key === "accounts" ? { role: role === "admin" ? "" : "teacher" } : {}),
  };
}

function rowLabel(tab, row) {
  if (tab.key === "academic-years") return row.name;
  if (tab.key === "classes") return `${row.name} · ${row.grade}`;
  if (tab.key === "courses") return `${row.code} · ${row.name}`;
  if (tab.key === "students") return `${row.first_name} ${row.last_name} · ${row.student_number}${row.user_id ? ` · compte #${row.user_id}` : ""}`;
  if (tab.key === "schedules") return `${row.course?.name || "Matière"} · ${row.school_class?.name || "Classe"} · ${row.starts_at}`;
  if (tab.key === "parent-students") return `${row.parent?.name || `Parent ${row.parent_id}`} → ${row.student?.first_name || "Élève"} ${row.student?.last_name || ""}`;
  if (tab.key === "accounts") return `${row.name} · ${row.role} · #${row.id}`;
  return "";
}

function Administration() {
  const [storedSession] = useState(getStoredSession);
  const { token } = storedSession;
  const [user, setUser] = useState(storedSession.user);
  const [tabKey, setTabKey] = useState("academic-years");
  const [items, setItems] = useState([]);
  const [references, setReferences] = useState({ years: [], classes: [], courses: [], students: [], teachers: [], parents: [], student_accounts: [] });
  const [form, setForm] = useState({});
  const [editing, setEditing] = useState(null);
  const [loading, setLoading] = useState(Boolean(token));
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const [accountFilters, setAccountFilters] = useState({});
  const [accountFilterDraft, setAccountFilterDraft] = useState({ search: "", role: "", student_profile: "", parent_links: "" });

  const tab = useMemo(() => BASE_TABS.find((item) => item.key === tabKey) || BASE_TABS[0], [tabKey]);
  const fields = useMemo(() => tab.key === "accounts" ? tab.fields.map((field) => field.name === "role" ? { ...field, options: user?.role === "admin" ? [["direction", "Direction"]] : [["direction", "Direction"], ["teacher", "Enseignant"]] } : field) : tab.fields, [tab, user]);
  const authorized = ["admin", "direction"].includes(user?.role);

  const loadResource = useCallback(async (key = tabKey) => {
    if (!token) return;
    setLoading(true);
    setError("");
    try {
      const accountQuery = new URLSearchParams({ per_page: "100", ...accountFilters }).toString();
      const [meResponse, resourceResponse] = await Promise.all([
        apiRequest("/user", { token }),
        apiRequest(`/${ENDPOINTS[key]}${key === "accounts" ? `?${accountQuery}` : ""}`, { token }),
      ]);
      const mePayload = await responseMessage(meResponse, "Session expirée.");
      const currentUser = mePayload.data || storedSession.user;
      setUser(currentUser);
      const resourcePayload = await responseMessage(resourceResponse, "Impossible de charger cette rubrique.");
      const records = unwrapCollection(resourcePayload);
      setItems(records);
      if (key !== "accounts") setReferences((previous) => ({ ...previous, [key === "academic-years" ? "years" : key]: records }));
      setForm(blankForm(key, currentUser.role));
      setEditing(null);
    } catch (requestError) {
      setError(requestError.message);
      setItems([]);
    } finally {
      setLoading(false);
    }
  }, [accountFilters, tabKey, token, storedSession.user]);

  useEffect(() => { loadResource(tabKey); }, [loadResource, tabKey]);

  useEffect(() => {
    if (!token || !authorized) return;
    let active = true;
    async function loadReferences() {
      const refs = [
        ["years", "/academic-years"], ["classes", "/classes"], ["courses", "/courses"], ["students", "/students"],
        ["teachers", "/admin/users?role=teacher&per_page=100"], ["parents", "/admin/users?role=parent&per_page=100"],
        ["student_accounts", "/admin/users?role=student&student_profile=missing&per_page=100"],
      ];
      const entries = await Promise.all(refs.map(async ([key, path]) => {
        try {
          const payload = await responseMessage(await apiRequest(path, { token }), "");
          return [key, unwrapCollection(payload)];
        } catch { return [key, []]; }
      }));
      if (active) setReferences(Object.fromEntries(entries));
    }
    loadReferences();
    return () => { active = false; };
  }, [token, authorized]);

  function startEdit(item) {
    const next = {};
    fields.forEach((field) => {
      const value = item[field.name];
      next[field.name] = field.type === "checkbox" ? Boolean(value) : value == null ? "" : field.type === "time" ? String(value).slice(0, 5) : String(value);
    });
    setForm(next);
    setEditing(item);
    setNotice("");
  }

  async function submit(event) {
    event.preventDefault();
    setBusy(true);
    setError("");
    setNotice("");
    const payload = {};
    fields.forEach((field) => {
      const value = form[field.name];
      if (field.type === "checkbox") payload[field.name] = Boolean(value);
      else if (value !== "" && value !== undefined) payload[field.name] = field.type === "number" || (field.type === "select" && (field.name.endsWith("_id") || field.name === "day_of_week")) ? Number(value) : value;
      else if (["track", "description", "phone", "gender", "date_of_birth", "enrollment_date", "room"].includes(field.name)) payload[field.name] = null;
    });
    try {
      const endpoint = `/${ENDPOINTS[tab.key]}${editing ? `/${editing.id}` : ""}`;
      const response = await apiRequest(endpoint, { method: editing ? "PATCH" : "POST", token, body: JSON.stringify(payload) });
      const result = await responseMessage(response, "Impossible d’enregistrer ces informations.");
      setNotice(tab.key === "accounts" && result.data?.id
        ? `${result.message || "Compte créé."} Identifiant du compte : #${result.data.id}.`
        : result.message || "Enregistrement effectué.");
      await loadResource(tab.key);
    } catch (requestError) {
      setError(requestError.message);
    } finally {
      setBusy(false);
    }
  }

  async function remove(item) {
    if (!window.confirm(`Supprimer « ${rowLabel(tab, item)} » ?`)) return;
    setBusy(true);
    setError("");
    setNotice("");
    try {
      const response = await apiRequest(`/${ENDPOINTS[tab.key]}/${item.id}`, { method: "DELETE", token });
      const result = await responseMessage(response, "Impossible de supprimer cet élément.");
      setNotice(result.message || "Élément supprimé.");
      await loadResource(tab.key);
    } catch (requestError) {
      setError(requestError.message);
    } finally {
      setBusy(false);
    }
  }

  function optionsFor(field) {
    if (field.options) return field.options;
    const source = references[field.option] || [];
    return source.map((item) => [String(item.id), item.name || `${item.first_name || ""} ${item.last_name || ""}`.trim() || `#${item.id}`]);
  }

  function applyAccountFilters(event) {
    event.preventDefault();
    const filters = Object.fromEntries(Object.entries(accountFilterDraft).filter(([, value]) => value));
    setAccountFilters(filters);
  }

  function describeAccount(item) {
    if (item.role === "student") {
      return item.student_profile
        ? `Fiche élève liée · ${item.student_profile.student_number} · ${item.student_profile.school_class?.name || "Classe non définie"}`
        : "Aucune fiche élève liée";
    }
    if (item.role === "parent") {
      const links = item.parent_links || [];
      return links.length
        ? links.map((link) => `${link.student?.first_name || "Élève"} ${link.student?.last_name || ""}`).join(", ")
        : "Aucun enfant lié";
    }
    return item.phone || item.email;
  }

  if (!token) return <main className="platform-page"><PageHeader eyebrow="Administration" title="Configuration" description="Connectez-vous avec un compte autorisé pour administrer la plateforme." /><a className="platform-link-button" href="/connexion">Se connecter</a></main>;

  return (
    <main className="platform-page administration-page">
      <PageHeader eyebrow="Administration" title="Gestion de l’établissement" description="Configurez les classes, les élèves et les cours utilisés pour le suivi des présences." />
      <Notice type="error">{error}</Notice><Notice type="success">{notice}</Notice>
      {!authorized ? <Notice type="warning">Cette rubrique est réservée à la direction et à l’administration.</Notice> : <>
        <div className="administration-tabs" role="tablist" aria-label="Rubriques d’administration">
          {BASE_TABS.map((item) => <button type="button" role="tab" aria-selected={tabKey === item.key} className={tabKey === item.key ? "active" : ""} key={item.key} onClick={() => setTabKey(item.key)}>{item.label}</button>)}
        </div>
        <div className="administration-layout">
          <section className="platform-card administration-form-card">
            <div className="administration-section-heading"><h2>{editing ? `Modifier : ${rowLabel(tab, editing)}` : tab.key === "accounts" ? tab.title : `Ajouter : ${tab.title}`}</h2>{editing && <button className="platform-button platform-button--secondary platform-button--small" type="button" onClick={() => { setEditing(null); setForm(blankForm(tab.key, user?.role)); }}><FiX />Annuler</button>}</div>
            {loading && !items.length ? <Loading label="Chargement des données…" /> : <form className="platform-form" onSubmit={submit}>
              {fields.map((field) => <label className={field.full ? "full-width" : ""} key={field.name}>{field.label}
                {field.type === "textarea" ? <textarea required={field.required} value={form[field.name] || ""} onChange={(event) => setForm({ ...form, [field.name]: event.target.value })} />
                  : field.type === "select" ? <select required={field.required} value={form[field.name] ?? ""} onChange={(event) => setForm({ ...form, [field.name]: event.target.value })}><option value="">Choisir…</option>{optionsFor(field).map(([value, label]) => <option value={value} key={value}>{label}</option>)}</select>
                    : field.type === "checkbox" ? <input type="checkbox" checked={Boolean(form[field.name])} onChange={(event) => setForm({ ...form, [field.name]: event.target.checked })} />
                      : <input type={field.type || "text"} required={field.required} step={field.step} min={field.min} value={form[field.name] || ""} onChange={(event) => setForm({ ...form, [field.name]: event.target.value })} />}
                {field.hint && <small>{field.hint}</small>}
              </label>)}
              {tab.key === "parent-students" && <p className="admin-form-hint full-width">Seuls les comptes parent et les élèves déjà enregistrés peuvent être liés.</p>}
              {tab.key === "schedules" && <p className="admin-form-hint full-width">Seuls les comptes ayant le rôle enseignant sont proposés.</p>}
              <div className="platform-actions full-width"><button className="platform-button" type="submit" disabled={busy}>{busy ? "Enregistrement…" : editing ? "Enregistrer les modifications" : <><FiPlus />Créer</>}</button></div>
            </form>}
          </section>

          <section className="platform-card administration-list-card">
            <div className="administration-section-heading"><h2>{`Éléments : ${tab.label}`}</h2><button className="platform-button platform-button--secondary platform-button--small" type="button" onClick={() => loadResource(tab.key)} disabled={loading}><FiRefreshCw />Actualiser</button></div>
            {loading ? <Loading /> : tab.key === "accounts" ? <>
              <form className="admin-user-filters" onSubmit={applyAccountFilters}>
                <input aria-label="Rechercher un compte" value={accountFilterDraft.search} onChange={(event) => setAccountFilterDraft({ ...accountFilterDraft, search: event.target.value })} placeholder="Nom, e-mail ou téléphone" />
                <select aria-label="Filtrer les comptes par rôle" value={accountFilterDraft.role} onChange={(event) => setAccountFilterDraft({ ...accountFilterDraft, role: event.target.value })}><option value="">Tous les rôles</option><option value="admin">Admin</option><option value="direction">Direction</option><option value="teacher">Enseignant</option><option value="student">Élève</option><option value="parent">Parent</option></select>
                <select aria-label="Filtrer les profils élèves" value={accountFilterDraft.student_profile} onChange={(event) => setAccountFilterDraft({ ...accountFilterDraft, student_profile: event.target.value })}><option value="">Tous les profils élève</option><option value="present">Fiche liée</option><option value="missing">Fiche manquante</option></select>
                <select aria-label="Filtrer les liens parent-élève" value={accountFilterDraft.parent_links} onChange={(event) => setAccountFilterDraft({ ...accountFilterDraft, parent_links: event.target.value })}><option value="">Tous les parents</option><option value="present">Enfant lié</option><option value="missing">Lien manquant</option></select>
                <button className="platform-button platform-button--small" type="submit">Filtrer</button>
              </form>
              {!items.length ? <EmptyState title="Aucun compte trouvé">Créez un compte équipe ou modifiez les filtres.</EmptyState> : <div className="admin-items">{items.map((item) => <article className="admin-item admin-user-row" key={item.id}>
                <div className="admin-user-info"><strong>{rowLabel(tab, item)}</strong><small>{describeAccount(item)}</small></div>
                <div>{item.id !== user?.id && item.role !== "admin" && <button className="admin-icon-button admin-icon-button--danger" type="button" aria-label={`Supprimer ${item.name}`} onClick={() => remove(item)} disabled={busy}><FiTrash2 /></button>}</div>
              </article>)}</div>}
            </> : !items.length ? <EmptyState title="Aucun élément">Créez le premier élément avec le formulaire.</EmptyState> : <div className="admin-items">{items.map((item) => <article className="admin-item" key={item.id}><span>{rowLabel(tab, item)}</span><div><button className="admin-icon-button" type="button" aria-label={`Modifier ${rowLabel(tab, item)}`} onClick={() => startEdit(item)}><FiEdit2 /></button><button className="admin-icon-button admin-icon-button--danger" type="button" aria-label={`Supprimer ${rowLabel(tab, item)}`} onClick={() => remove(item)} disabled={busy}><FiTrash2 /></button></div></article>)}</div>}
          </section>
        </div>
      </>}
    </main>
  );
}

export default Administration;
