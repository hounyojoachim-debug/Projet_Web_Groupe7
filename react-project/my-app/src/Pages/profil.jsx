import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { apiRequest, getStoredSession, AUTH_USER_KEY, responseMessage } from "../lib/api";
import { Notice, PageHeader } from "../components/PlatformUi";
import "./profil.scss";

function Profil() {
  const [stored] = useState(getStoredSession);
  const [form, setForm] = useState({ name: stored.user?.name || "", email: stored.user?.email || "", phone: stored.user?.phone || "", current_password: "", password: "", password_confirmation: "" });
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    if (!stored.token) return;
    apiRequest("/user", { token: stored.token })
      .then((response) => responseMessage(response, "Session expirée."))
      .then((payload) => setForm((current) => ({ ...current, name: payload.data.name, email: payload.data.email, phone: payload.data.phone || "" })))
      .catch((requestError) => setError(requestError.message));
  }, [stored.token]);

  async function saveProfile(event) {
    event.preventDefault();
    setBusy(true);
    setError("");
    setNotice("");
    const body = { name: form.name, email: form.email, phone: form.phone || null };
    if (form.password) Object.assign(body, { current_password: form.current_password, password: form.password, password_confirmation: form.password_confirmation });
    try {
      const payload = await responseMessage(await apiRequest("/user", { method: "PATCH", token: stored.token, body: JSON.stringify(body) }), "Impossible de mettre à jour le compte.");
      localStorage.setItem(AUTH_USER_KEY, JSON.stringify(payload.data));
      window.dispatchEvent(new Event("presence-session-updated"));
      setForm((current) => ({ ...current, ...payload.data, current_password: "", password: "", password_confirmation: "" }));
      setNotice(payload.message || "Profil mis à jour.");
    } catch (requestError) {
      setError(requestError.message);
    } finally {
      setBusy(false);
    }
  }

  if (!stored.token) return <main className="platform-page"><PageHeader eyebrow="Compte" title="Mon profil" description="Connectez-vous pour gérer vos informations." /><Link className="platform-link-button" to="/connexion">Se connecter</Link></main>;

  return (
    <main className="platform-page profil-page">
      <PageHeader eyebrow="Compte" title="Mon profil" description={`Identifiant de compte : #${stored.user?.id || "—"}`} />
      <Notice type="error">{error}</Notice><Notice type="success">{notice}</Notice>
      <section className="platform-card profil-card">
        <form className="platform-form" onSubmit={saveProfile}>
          <label>Nom complet<input value={form.name} onChange={(event) => setForm({ ...form, name: event.target.value })} required /></label>
          <label>Adresse e-mail<input type="email" value={form.email} onChange={(event) => setForm({ ...form, email: event.target.value })} required /></label>
          <label>Téléphone<input type="tel" value={form.phone} onChange={(event) => setForm({ ...form, phone: event.target.value })} /></label>
          <div className="profil-password-section full-width"><h2>Changer le mot de passe</h2><p>Laissez ces champs vides pour conserver le mot de passe actuel.</p></div>
          <label>Mot de passe actuel<input type="password" autoComplete="current-password" value={form.current_password} onChange={(event) => setForm({ ...form, current_password: event.target.value })} required={Boolean(form.password)} /></label>
          <label>Nouveau mot de passe<input type="password" minLength="8" autoComplete="new-password" value={form.password} onChange={(event) => setForm({ ...form, password: event.target.value })} /></label>
          <label>Confirmer le nouveau mot de passe<input type="password" minLength="8" autoComplete="new-password" value={form.password_confirmation} onChange={(event) => setForm({ ...form, password_confirmation: event.target.value })} required={Boolean(form.password)} /></label>
          <div className="platform-actions full-width"><button className="platform-button" type="submit" disabled={busy}>{busy ? "Enregistrement…" : "Enregistrer les changements"}</button></div>
        </form>
      </section>
    </main>
  );
}

export default Profil;
