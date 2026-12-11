import { useEffect, useRef, useState } from "react";
import { FiCamera, FiCheckCircle, FiClock, FiRefreshCw, FiX } from "react-icons/fi";
import { apiRequest, AUTH_TOKEN_KEY, AUTH_USER_KEY, getStoredSession, responseMessage } from "../lib/api";
import "./presence.scss";

const UUID_PATTERN = /^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;

function collectionFrom(payload) {
  const value = payload?.data?.data ?? payload?.data ?? [];
  return Array.isArray(value) ? value : [];
}

function Presence() {
  const [token, setToken] = useState(null);
  const [user, setUser] = useState(null);
  const [schedules, setSchedules] = useState([]);
  const [scheduleId, setScheduleId] = useState("");
  const [session, setSession] = useState(null);
  const [qrImage, setQrImage] = useState("");
  const [qrToken, setQrToken] = useState("");
  const [scanning, setScanning] = useState(false);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState("");
  const [error, setError] = useState("");
  const [manualStatuses, setManualStatuses] = useState({});
  const videoRef = useRef(null);

  useEffect(() => {
    const stored = getStoredSession();
    setToken(stored.token);
    setUser(stored.user);
    if (!stored.token) return;

    apiRequest("/user", { token: stored.token })
      .then((response) => responseMessage(response, "Session expirée."))
      .then((payload) => setUser(payload?.data ?? stored.user))
      .catch((requestError) => {
        localStorage.removeItem(AUTH_TOKEN_KEY);
        localStorage.removeItem(AUTH_USER_KEY);
        setToken(null);
        setUser(null);
        setError(requestError.message);
      });
  }, []);

  useEffect(() => {
    if (!token || user?.role !== "teacher") return;

    let active = true;
    apiRequest(`/schedules?teacher_id=${encodeURIComponent(user.id)}`, { token })
      .then((response) => responseMessage(response, "Impossible de charger les cours."))
      .then((payload) => {
        if (active) setSchedules(collectionFrom(payload));
      })
      .catch((requestError) => {
        if (active) setError(requestError.message);
      });

    return () => { active = false; };
  }, [token, user]);

  useEffect(() => {
    if (!session?.qr_token) {
      setQrImage("");
      return undefined;
    }

    let objectUrl = "";
    let active = true;
    const imageUrl = new URL("https://api.qrserver.com/v1/create-qr-code/");
    imageUrl.searchParams.set("size", "280x280");
    imageUrl.searchParams.set("data", session.qr_token);
    imageUrl.searchParams.set("format", "png");

    fetch(imageUrl)
      .then((response) => {
        if (!response.ok) throw new Error("Le code QR n’a pas pu être généré.");
        return response.blob();
      })
      .then((image) => {
        objectUrl = URL.createObjectURL(image);
        if (active) setQrImage(objectUrl);
      })
      .catch((requestError) => {
        if (active) setError(requestError.message);
      });

    return () => {
      active = false;
      if (objectUrl) URL.revokeObjectURL(objectUrl);
    };
  }, [session?.qr_token]);

  useEffect(() => {
    if (!scanning || !videoRef.current) return undefined;

    let stopped = false;
    let stream;
    let timeoutId;

    async function readCamera() {
      try {
        if (!("BarcodeDetector" in window)) {
          setError("La lecture caméra n’est pas prise en charge par ce navigateur. Saisissez le code UUID ci-dessous.");
          setScanning(false);
          return;
        }

        stream = await navigator.mediaDevices.getUserMedia({
          audio: false,
          video: { facingMode: { ideal: "environment" } },
        });
        if (stopped) return;

        videoRef.current.srcObject = stream;
        await videoRef.current.play();
        const detector = new window.BarcodeDetector({ formats: ["qr_code"] });

        const scanFrame = async () => {
          if (stopped || !videoRef.current) return;
          try {
            const codes = await detector.detect(videoRef.current);
            const value = codes[0]?.rawValue?.trim();
            if (value) {
              setQrToken(value);
              setMessage("Code QR lu. Confirmez l’envoi pour enregistrer votre présence.");
              setScanning(false);
              return;
            }
          } catch {
            // Continue while the camera is warming up or the frame is not readable.
          }
          timeoutId = window.setTimeout(scanFrame, 250);
        };

        scanFrame();
      } catch {
        setError("Impossible d’accéder à la caméra. Vérifiez les autorisations ou saisissez le code UUID.");
        setScanning(false);
      }
    }

    readCamera();
    return () => {
      stopped = true;
      window.clearTimeout(timeoutId);
      stream?.getTracks().forEach((track) => track.stop());
      if (videoRef.current) videoRef.current.srcObject = null;
    };
  }, [scanning]);

  async function openAttendance(event) {
    event.preventDefault();
    if (!scheduleId) return;
    setBusy(true);
    setError("");
    setMessage("");
    try {
      const response = await apiRequest("/attendance-sessions", {
        method: "POST",
        token,
        body: JSON.stringify({ schedule_id: Number(scheduleId) }),
      });
      const payload = await responseMessage(response, "Impossible d’ouvrir la séance.");
      const opened = payload?.data ?? {};
      setSession({ ...opened.session, qr_token: opened.qr_token });
      setMessage("Séance ouverte. Les élèves peuvent scanner le code.");
    } catch (requestError) {
      setError(requestError.message);
    } finally {
      setBusy(false);
    }
  }

  async function closeAttendance() {
    if (!session?.id) return;
    setBusy(true);
    setError("");
    try {
      const response = await apiRequest(`/attendance-sessions/${session.id}/close`, {
        method: "POST",
        token,
      });
      await responseMessage(response, "Impossible de clôturer la séance.");
      setSession(null);
      setMessage("Séance clôturée.");
    } catch (requestError) {
      setError(requestError.message);
    } finally {
      setBusy(false);
    }
  }

  async function markStudent(event, attendance) {
    event.preventDefault();
    const status = manualStatuses[attendance.student_id] || attendance.status;
    setBusy(true);
    setError("");
    try {
      const response = await apiRequest(`/attendance-sessions/${session.id}/mark`, {
        method: "POST",
        token,
        body: JSON.stringify({ student_id: attendance.student_id, status }),
      });
      await responseMessage(response, "Impossible de mettre à jour la présence.");
      setSession((current) => ({
        ...current,
        attendances: current.attendances?.map((item) => item.student_id === attendance.student_id ? { ...item, status } : item),
      }));
      setMessage("Présence mise à jour.");
    } catch (requestError) {
      setError(requestError.message);
    } finally {
      setBusy(false);
    }
  }

  async function submitScan(event) {
    event.preventDefault();
    const cleanedToken = qrToken.trim();
    if (!UUID_PATTERN.test(cleanedToken)) {
      setError("Saisissez un UUID valide ou scannez le code QR de votre enseignant.");
      return;
    }

    setBusy(true);
    setError("");
    setMessage("");
    try {
      const response = await apiRequest("/attendance/scan", {
        method: "POST",
        token,
        body: JSON.stringify({ qr_token: cleanedToken }),
      });
      const payload = await responseMessage(response, "Le scan n’a pas pu être enregistré.");
      const status = payload?.data?.status;
      setMessage(status === "late" ? "Présence enregistrée avec retard." : "Présence enregistrée avec succès.");
      setQrToken("");
    } catch (requestError) {
      setError(requestError.message);
    } finally {
      setBusy(false);
    }
  }

  if (!token || !user) {
    return (
      <main className="presence-page">
        <section className="presence-empty">
          <span className="presence-kicker">School Presence</span>
          <h1>Connectez-vous pour gérer les présences</h1>
          <p>La création d’une séance et le scan QR nécessitent un compte connecté.</p>
          <a className="presence-primary-link" href="/connexion">Aller à la connexion</a>
        </section>
      </main>
    );
  }

  const isTeacher = user.role === "teacher";
  const isStudent = user.role === "student";

  if (!isTeacher && !isStudent) {
    return (
      <main className="presence-page">
        <section className="presence-empty">
          <span className="presence-kicker">School Presence</span>
          <h1>Accès réservé</h1>
          <p>La gestion du QR code est disponible pour les enseignants et les élèves.</p>
        </section>
      </main>
    );
  }

  return (
    <main className="presence-page">
      <header className="presence-heading">
        <div>
          <span className="presence-kicker">Suivi des cours</span>
          <h1>Gestion des présences</h1>
          <p>{isTeacher ? "Ouvrez une séance et affichez son QR code aux élèves." : "Scannez le QR code affiché par votre enseignant."}</p>
        </div>
        <div className="presence-user"><span className="presence-user-dot" />{user.name}</div>
      </header>

      {error && <div className="presence-alert presence-alert--error" role="alert"><FiX />{error}</div>}
      {message && <div className="presence-alert presence-alert--success" role="status"><FiCheckCircle />{message}</div>}

      {isTeacher ? (
        <div className="presence-grid">
          <section className="presence-card presence-open-card">
            <div className="presence-card-icon"><FiClock /></div>
            <span className="presence-card-eyebrow">Espace enseignant</span>
            <h2>Ouvrir une séance</h2>
            <p>Choisissez le cours du jour. Un QR code unique sera créé pour la séance.</p>
            <form className="presence-form" onSubmit={openAttendance}>
              <label htmlFor="attendance-schedule">Cours et classe</label>
              <select id="attendance-schedule" value={scheduleId} onChange={(event) => setScheduleId(event.target.value)} required>
                <option value="">Sélectionner un cours</option>
                {schedules.map((schedule) => (
                  <option key={schedule.id} value={schedule.id}>
                    {schedule.course?.name || schedule.course_name || `Cours ${schedule.id}`} · {schedule.school_class?.name || schedule.schoolClass?.name || "Classe"}
                  </option>
                ))}
              </select>
              {schedules.length === 0 && <span className="presence-hint">Aucun cours disponible pour votre compte.</span>}
              <button className="presence-button" type="submit" disabled={busy || !scheduleId}>
                {busy ? "Ouverture…" : "Ouvrir la présence"}
              </button>
            </form>
          </section>

          <section className={`presence-card presence-qr-card${session ? " is-active" : ""}`}>
            {session ? (
              <>
                <span className="presence-card-eyebrow">Séance ouverte</span>
                <h2>Faites scanner ce code</h2>
                <div className="presence-qr-frame">
                  {qrImage ? <img src={qrImage} alt="Code QR de présence à présenter aux élèves" /> : <div className="presence-qr-loading"><FiRefreshCw />Préparation du QR code…</div>}
                </div>
                <p className="presence-qr-caption">Ce code est lié à cette séance et sera désactivé à sa clôture.</p>
                <button className="presence-button presence-button--outline" type="button" onClick={closeAttendance} disabled={busy}>
                  {busy ? "Clôture…" : "Clôturer la séance"}
                </button>
                {!!session.attendances?.length && <div className="presence-attendance-list">
                  <h3>Liste de la classe</h3>
                  {session.attendances.map((attendance) => <form className="presence-attendance-row" key={attendance.id} onSubmit={(event) => markStudent(event, attendance)}>
                    <span>{attendance.student?.first_name} {attendance.student?.last_name}</span>
                    <select value={manualStatuses[attendance.student_id] || attendance.status} onChange={(event) => setManualStatuses({ ...manualStatuses, [attendance.student_id]: event.target.value })} aria-label={`Statut de ${attendance.student?.first_name || "l’élève"}`}>
                      <option value="present">Présent</option><option value="absent">Absent</option><option value="late">En retard</option><option value="excused">Justifié</option>
                    </select>
                    <button className="presence-button presence-button--small" type="submit" disabled={busy}>Enregistrer</button>
                  </form>)}
                </div>}
              </>
            ) : (
              <div className="presence-qr-placeholder">
                <div className="presence-qr-placeholder-icon"><FiCamera /></div>
                <h2>Votre QR code apparaîtra ici</h2>
                <p>Ouvrez une séance pour générer le code unique à afficher en classe.</p>
              </div>
            )}
          </section>
        </div>
      ) : (
        <section className="presence-card presence-student-card">
          <div className="presence-scan-copy">
            <div className="presence-card-icon"><FiCamera /></div>
            <span className="presence-card-eyebrow">Espace élève</span>
            <h2>Scanner le QR code</h2>
            <p>Votre présence est enregistrée avec votre compte dès que vous confirmez le scan.</p>
            <button className="presence-button" type="button" onClick={() => { setError(""); setScanning((value) => !value); }}>
              <FiCamera />{scanning ? "Arrêter la caméra" : "Ouvrir la caméra"}
            </button>
          </div>
          <div className="presence-scanner-wrap">
            {scanning ? <video ref={videoRef} className="presence-video" playsInline muted aria-label="Aperçu de la caméra pour scanner le QR code" /> : <div className="presence-camera-placeholder"><FiCamera /><span>L’aperçu caméra s’affichera ici</span></div>}
            {scanning && <span className="presence-scan-frame" aria-hidden="true" />}
          </div>
          <form className="presence-form presence-token-form" onSubmit={submitScan}>
            <label htmlFor="qr-token">Ou saisir le code UUID</label>
            <input id="qr-token" type="text" value={qrToken} onChange={(event) => setQrToken(event.target.value)} placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx" autoComplete="off" />
            <button className="presence-button" type="submit" disabled={busy || !qrToken.trim()}>
              {busy ? "Enregistrement…" : "Confirmer ma présence"}
            </button>
          </form>
        </section>
      )}
    </main>
  );
}

export default Presence;
