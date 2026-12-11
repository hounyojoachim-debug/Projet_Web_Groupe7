import { useState } from "react";
import { Link, useNavigate, useSearchParams } from "react-router-dom";
import { apiRequest, AUTH_TOKEN_KEY, AUTH_USER_KEY, responseMessage } from "../lib/api";
import "./connexion.scss";

function Connexion() {
  const navigate = useNavigate();
  const [searchParams] = useSearchParams();
  const [mode, setMode] = useState(searchParams.get("token") ? "reset" : searchParams.get("mode") === "register" ? "register" : "login");
  const [role, setRole] = useState("student");
  const [name, setName] = useState("");
  const [phone, setPhone] = useState("");
  const [email, setEmail] = useState(searchParams.get("email") || "");
  const [password, setPassword] = useState("");
  const [passwordConfirmation, setPasswordConfirmation] = useState("");
  const [resetToken, setResetToken] = useState(searchParams.get("token") || "");
  const [error, setError] = useState("");
  const [message, setMessage] = useState("");
  const [busy, setBusy] = useState(false);

  async function handleSubmit(event) {
    event.preventDefault();
    setBusy(true);
    setError("");
    setMessage("");

    try {
      if (mode === "forgot") {
        const response = await apiRequest("/forgot-password", { method: "POST", body: JSON.stringify({ email }) });
        const payload = await responseMessage(response, "Impossible d’envoyer le lien.");
        setMessage(payload.message || "Si un compte correspond à cette adresse, un lien sera envoyé.");
      } else if (mode === "reset") {
        const response = await apiRequest("/reset-password", {
          method: "POST",
          body: JSON.stringify({ token: resetToken, email, password, password_confirmation: passwordConfirmation }),
        });
        const payload = await responseMessage(response, "Impossible de modifier le mot de passe.");
        setMessage(payload.message || "Mot de passe réinitialisé. Vous pouvez vous connecter.");
        setMode("login");
      } else {
        const registering = mode === "register";
        const response = await apiRequest(registering ? "/register" : "/login", {
          method: "POST",
          body: JSON.stringify(registering
            ? { name, email, phone: phone || null, role, password, password_confirmation: passwordConfirmation }
            : { email, password, device_name: "school-presence-web" }),
        });
        const payload = await responseMessage(response, registering ? "Inscription impossible." : "Connexion impossible.");
        localStorage.setItem(AUTH_TOKEN_KEY, payload.data.token);
        localStorage.setItem(AUTH_USER_KEY, JSON.stringify(payload.data.user));
        navigate("/accueil", { replace: true });
      }
    } catch (requestError) {
      setError(requestError.message);
    } finally {
      setBusy(false);
    }
  }

  return (
    <main className="connexion-page">
      <section className="connexion-card">
        <Link className="connexion-brand" to="/accueil" aria-label="School Presence, accueil">
          <span className="connexion-brand-mark">S</span>
          <span>School Presence</span>
        </Link>
        <span className="connexion-kicker">Votre espace scolaire</span>
        <h1>{mode === "register" ? "Créer un compte" : mode === "forgot" ? "Mot de passe oublié" : mode === "reset" ? "Nouveau mot de passe" : "Content de vous revoir"}</h1>
        <p className="connexion-intro">
          {mode === "register" ? "Inscrivez-vous comme élève ou parent pour accéder aux services de l’établissement." : mode === "forgot" ? "Nous vous enverrons un lien pour réinitialiser votre mot de passe." : mode === "reset" ? "Saisissez le code reçu par e-mail et choisissez un nouveau mot de passe." : "Connectez-vous pour accéder à vos cours et au suivi des présences."}
        </p>

        {error && <div className="connexion-error" role="alert">{error}</div>}
        {message && <div className="connexion-success" role="status">{message}</div>}

        <form className="connexion-form" onSubmit={handleSubmit}>
          {mode === "register" && <>
            <label htmlFor="connexion-name">Nom complet</label>
            <input id="connexion-name" type="text" value={name} onChange={(event) => setName(event.target.value)} autoComplete="name" required />
            <label htmlFor="connexion-phone">Téléphone <span>(facultatif)</span></label>
            <input id="connexion-phone" type="tel" value={phone} onChange={(event) => setPhone(event.target.value)} autoComplete="tel" />
            <fieldset className="connexion-role-select">
              <legend>Je suis</legend>
              <button type="button" className={role === "student" ? "selected" : ""} onClick={() => setRole("student")}>Élève</button>
              <button type="button" className={role === "parent" ? "selected" : ""} onClick={() => setRole("parent")}>Parent</button>
            </fieldset>
          </>}
          {mode === "reset" && <>
            <label htmlFor="connexion-reset-token">Code reçu par e-mail</label>
            <input id="connexion-reset-token" type="text" value={resetToken} onChange={(event) => setResetToken(event.target.value)} required />
          </>}
          <label htmlFor="connexion-email">Adresse e-mail</label>
          <input id="connexion-email" type="email" value={email} onChange={(event) => setEmail(event.target.value)} placeholder="nom@ecole.com" autoComplete="email" required />

          {mode !== "forgot" && <>
            <label htmlFor="connexion-password">{mode === "reset" ? "Nouveau mot de passe" : "Mot de passe"}</label>
            <input id="connexion-password" type="password" value={password} onChange={(event) => setPassword(event.target.value)} placeholder="8 caractères minimum" autoComplete={mode === "login" ? "current-password" : "new-password"} minLength="8" required />
          </>}
          {(mode === "register" || mode === "reset") && <>
            <label htmlFor="connexion-confirm-password">Confirmer le mot de passe</label>
            <input id="connexion-confirm-password" type="password" value={passwordConfirmation} onChange={(event) => setPasswordConfirmation(event.target.value)} autoComplete="new-password" minLength="8" required />
          </>}

          {mode === "login" && <button type="button" className="connexion-text-button" onClick={() => { setMode("forgot"); setError(""); setMessage(""); }}>Mot de passe oublié ?</button>}
          <button type="submit" disabled={busy}>
            {busy ? "Patientez…" : mode === "register" ? "Créer mon compte" : mode === "forgot" ? "Envoyer le lien" : mode === "reset" ? "Modifier le mot de passe" : "Se connecter"}
          </button>
        </form>
        <p className="connexion-footer">
          {mode === "login" ? <>Pas encore de compte ? <button type="button" onClick={() => { setMode("register"); setError(""); setMessage(""); }}>Créer un compte</button></> : <>Déjà inscrit ? <button type="button" onClick={() => { setMode("login"); setError(""); setMessage(""); }}>Se connecter</button></>}
          {mode === "register" && <small>Après inscription, l’établissement associera le profil scolaire de l’élève à son compte si nécessaire.</small>}
        </p>
      </section>
      <aside className="connexion-aside" aria-label="Suivi de la vie scolaire">
        <span className="connexion-aside-orbit connexion-aside-orbit--one" />
        <span className="connexion-aside-orbit connexion-aside-orbit--two" />
        <div className="connexion-aside-content">
          <span className="connexion-aside-label">Ensemble, chaque jour</span>
          <h2>Une présence qui compte.</h2>
          <p>Retrouvez vos cours, vos présences et les informations importantes de votre établissement.</p>
          <div className="connexion-aside-dots"><i /><i /><i /></div>
        </div>
      </aside>
    </main>
  );
}

export default Connexion;
