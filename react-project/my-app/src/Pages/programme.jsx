import { useEffect, useMemo, useState } from "react";
import { Link } from "react-router-dom";
import { FiCalendar, FiClock, FiMapPin } from "react-icons/fi";
import { apiRequest, getStoredSession, responseMessage, unwrapCollection } from "../lib/api";
import { EmptyState, Loading, Notice, PageHeader } from "../components/PlatformUi";
import "./programme.scss";

const WEEKDAYS = { 1: "Lundi", 2: "Mardi", 3: "Mercredi", 4: "Jeudi", 5: "Vendredi", 6: "Samedi", 7: "Dimanche" };

function Programme() {
  const [storedSession] = useState(getStoredSession);
  const { token } = storedSession;
  const [user, setUser] = useState(storedSession.user);
  const [schedules, setSchedules] = useState([]);
  const [loading, setLoading] = useState(Boolean(token));
  const [error, setError] = useState("");
  const [activeChild, setActiveChild] = useState("all");
  const [classes, setClasses] = useState([]);
  const [classFilter, setClassFilter] = useState("");

  useEffect(() => {
    if (!token) return undefined;
    let active = true;

    async function loadProgramme() {
      setLoading(true);
      setError("");
      try {
        const userPayload = await responseMessage(await apiRequest("/user", { token }), "Session expirée.");
        const currentUser = userPayload.data;
        if (!active) return;
        setUser(currentUser);

        if (["teacher", "admin", "direction"].includes(currentUser.role)) {
          const query = new URLSearchParams();
          if (currentUser.role === "teacher") query.set("teacher_id", currentUser.id);
          if (classFilter) query.set("school_class_id", classFilter);
          const [scheduleResponse, classResponse] = await Promise.all([
            apiRequest(`/schedules${query.size ? `?${query}` : ""}`, { token }),
            apiRequest("/classes", { token }),
          ]);
          const payload = await responseMessage(scheduleResponse, "Impossible de charger le programme.");
          const classPayload = await responseMessage(classResponse, "Impossible de charger les classes.");
          if (active) setClasses(unwrapCollection(classPayload));
          if (active) setSchedules(unwrapCollection(payload).map((item) => ({ ...item, child_name: "" })));
        } else {
          const profiles = currentUser.role === "student"
            ? [currentUser.student_profile].filter(Boolean)
            : (currentUser.children || []);
          const validProfiles = profiles.filter((profile) => profile.school_class_id);
          if (!validProfiles.length) {
            if (active) setSchedules([]);
          } else {
            const results = await Promise.all(validProfiles.map(async (profile) => {
              const payload = await responseMessage(await apiRequest(`/classes/${profile.school_class_id}/schedule`, { token }), "Impossible de charger le programme.");
              const name = `${profile.first_name} ${profile.last_name}`.trim();
              return unwrapCollection(payload).map((item) => ({ ...item, child_id: profile.id, child_name: currentUser.role === "parent" ? name : "" }));
            }));
            if (active) setSchedules(results.flat());
          }
        }
      } catch (requestError) {
        if (active) setError(requestError.message);
      } finally {
        if (active) setLoading(false);
      }
    }

    loadProgramme();
    return () => { active = false; };
  }, [token, classFilter]);

  const children = user?.role === "parent" ? user.children || [] : [];
  const visibleSchedules = useMemo(() => {
    const filtered = activeChild === "all" ? schedules : schedules.filter((item) => String(item.child_id) === activeChild);
    return [...filtered].sort((a, b) => a.day_of_week - b.day_of_week || a.starts_at.localeCompare(b.starts_at));
  }, [activeChild, schedules]);
  const profileMissing = user?.role === "student" && !user.student_profile;
  const childProfileMissing = user?.role === "parent" && !children.some((child) => child.school_class_id);

  return (
    <main className="platform-page programme-page">
      <PageHeader eyebrow="Cours et présences" title="Emploi du temps" description="Consultez les cours et horaires de votre classe ou sélectionnez une classe à suivre." />
      {error && <Notice type="error">{error}</Notice>}
      {!token ? <Notice type="warning">Connectez-vous pour afficher le programme. <Link to="/connexion">Se connecter</Link></Notice> : loading ? <Loading label="Chargement du programme…" /> : <>
        {(["teacher", "admin", "direction"].includes(user?.role) || children.length > 1) && <div className="programme-filters">
          {["teacher", "admin", "direction"].includes(user?.role) && <label htmlFor="programme-class">Classe<select id="programme-class" value={classFilter} onChange={(event) => setClassFilter(event.target.value)}><option value="">Toutes mes classes</option>{classes.map((schoolClass) => <option key={schoolClass.id} value={String(schoolClass.id)}>{schoolClass.name}</option>)}</select></label>}
          {children.length > 1 && <label htmlFor="programme-child">Élève<select id="programme-child" value={activeChild} onChange={(event) => setActiveChild(event.target.value)}><option value="all">Tous les enfants</option>{children.map((child) => <option key={child.id} value={String(child.id)}>{child.first_name} {child.last_name}</option>)}</select></label>}
        </div>}
        {profileMissing && <Notice type="warning">Votre compte élève doit être associé à une fiche scolaire par l’établissement pour afficher votre classe.</Notice>}
        {childProfileMissing && <Notice type="warning">Aucune classe n’est encore associée aux profils de vos enfants.</Notice>}
        {!visibleSchedules.length && !profileMissing && !childProfileMissing ? <EmptyState title="Aucun cours à afficher">Vérifiez que la classe possède un emploi du temps actif.</EmptyState> : null}
        <div className="programme-list">
          {visibleSchedules.map((item) => <article className="programme-item" key={`${item.id}-${item.child_name}`}>
            <div className="programme-day"><FiCalendar /><strong>{WEEKDAYS[item.day_of_week] || "Jour"}</strong></div>
            <div className="programme-main"><h2>{item.course?.name || "Cours"}</h2><p>{item.school_class?.name || "Classe"}{item.child_name ? ` · ${item.child_name}` : ""}</p></div>
            <div className="programme-detail"><FiClock /><span>{item.starts_at} – {item.ends_at}</span></div>
            <div className="programme-detail"><FiMapPin /><span>{item.room || "Salle à définir"}</span></div>
          </article>)}
        </div>
      </>}
    </main>
  );
}

export default Programme;
