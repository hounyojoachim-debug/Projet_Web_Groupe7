import { useCallback, useEffect, useRef, useState } from "react";
import { FiCamera, FiCheckCircle, FiClock, FiCopy, FiRefreshCw, FiX } from "react-icons/fi";
import { apiRequest, AUTH_TOKEN_KEY, AUTH_USER_KEY, getStoredSession, responseMessage } from "../lib/api";
import "./presence.scss";

const UUID_PATTERN = /^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;

function collectionFrom(payload) {
  const value = payload?.data?.data ?? payload?.data ?? [];
  return Array.isArray(value) ? value : [];
}

function requestMatchesAttendance(request, attendance, session) {
  if (Number(request.student_id) !== Number(attendance.student_id)) return false;
  if (request.attendance_id) return Number(request.attendance_id) === Number(attendance.id);
  if (!request.start_date && !request.end_date) return false;
  const date = session?.session_date;
  return Boolean(date && (!request.start_date || date >= request.start_date) && (!request.end_date || date <= request.end_date));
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
  const [uuidCopied, setUuidCopied] = useState(false);
  const [openSessions, setOpenSessions] = useState([]);
  const [closedSessions, setClosedSessions] = useState([]);
  const [approvedRequests, setApprovedRequests] = useState([]);
  const [approvedLoading, setApprovedLoading] = useState(false);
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
    if (!token || !["teacher", "direction"].includes(user?.role)) return;

    let active = true;
    const query = user.role === "teacher" ? `?teacher_id=${encodeURIComponent(user.id)}` : "";
    apiRequest(`/schedules${query}`, { token })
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
    if (!token || !["teacher", "direction"].includes(user?.role)) return undefined;
    let active = true;
    const status = user.role === "direction" ? "open" : "closed";
    apiRequest(`/attendance-sessions?status=${status}`, { token })
      .then((response) => responseMessage(response, "Impossible de charger les séances."))
      .then((payload) => {
        if (!active) return;
        const records = collectionFrom(payload);
        if (user.role === "direction") {
          setOpenSessions(records);
          if (records.length) setSession((current) => current || records[0]);
        } else setClosedSessions(records);
      })
      .catch((requestError) => { if (active) setError(requestError.message); });
    return () => { active = false; };
  }, [token, user]);

  const loadApprovedRequests = useCallback(async () => {
    if (!token || user?.role !== "teacher") return;
    setApprovedLoading(true);
    try {
      const response = await apiRequest("/teacher/absence-requests/approved?per_page=100", { token });
      const payload = await responseMessage(response, "Impossible de charger les permissions acceptées.");
      setApprovedRequests(collectionFrom(payload));
    } catch (requestError) { setError(requestError.message); }
    finally { setApprovedLoading(false); }
  }, [token, user?.role]);

  useEffect(() => { loadApprovedRequests(); }, [loadApprovedRequests]);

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
      if (!navigator.mediaDevices?.getUserMedia) {
        setError(window.isSecureContext
          ? "Ce navigateur ne donne pas accès à la caméra. Saisissez l’UUID affiché par l’enseignant."
          : "La caméra exige une connexion sécurisée (HTTPS ou localhost). Saisissez l’UUID affiché par l’enseignant.");
        setScanning(false);
        return;
      }

      try {
        try {
          stream = await navigator.mediaDevices.getUserMedia({ audio: false, video: { facingMode: { ideal: "environment" } } });
        } catch (cameraError) {
          if (["NotAllowedError", "SecurityError"].includes(cameraError.name)) throw cameraError;
          stream = await navigator.mediaDevices.getUserMedia({ audio: false, video: true });
        }
        if (stopped) return;

        videoRef.current.srcObject = stream;
        await videoRef.current.play();
        let detector = null;
        if ("BarcodeDetector" in window) {
          try { detector = new window.BarcodeDetector({ formats: ["qr_code"] }); } catch { detector = null; }
        }

        if (!detector) {
          setError("La caméra est ouverte, mais ce navigateur ne sait pas décoder les QR codes. Saisissez l’UUID ci-dessous.");
          return;
        }
        setError("");
        setMessage("Caméra active : placez le QR code dans le cadre.");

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
      } catch (cameraError) {
        const messageByName = {
          NotAllowedError: "Accès caméra refusé. Autorisez la caméra dans le navigateur, puis réessayez.",
          NotFoundError: "Aucune caméra n’a été détectée sur cet appareil.",
          NotReadableError: "La caméra est déjà utilisée par une autre application.",
          OverconstrainedError: "La caméra arrière n’est pas disponible. Réessayez avec la caméra par défaut.",
        };
        setError(messageByName[cameraError.name] || "Impossible d’ouvrir la caméra. Vérifiez les autorisations ou saisissez l’UUID.");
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
      const openedSession = { ...opened.session, qr_token: opened.qr_token };
      setSession(openedSession);
      if (isDirection) setOpenSessions((current) => [openedSession, ...current.filter((item) => item.id !== openedSession.id)]);
      setMessage(isTeacher ? "Séance ouverte. Les élèves peuvent scanner le code." : "Liste ouverte. Vous pouvez maintenant saisir les présences.");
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
      const payload = await responseMessage(response, "Impossible de clôturer la séance.");
      const closedSession = payload?.data;
      if (closedSession) {
        setSession(closedSession);
        setClosedSessions((current) => [closedSession, ...current.filter((item) => item.id !== closedSession.id)]);
      }
      setMessage("Séance clôturée.");
    } catch (requestError) {
      setError(requestError.message);
    } finally {
      setBusy(false);
    }
  }

  async function markStudent(event, attendance, forcedStatus = null) {
    event?.preventDefault();
    const status = forcedStatus || manualStatuses[attendance.student_id] || attendance.status;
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
      setClosedSessions((current) => current.map((item) => item.id !== session.id ? item : {
        ...item,
        attendances: item.attendances?.map((row) => row.student_id === attendance.student_id ? { ...row, status } : row),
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
  const isDirection = user.role === "direction";
  const isStudent = user.role === "student";
  const canManageAttendance = isTeacher || isDirection;

  if (!canManageAttendance && !isStudent) {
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
          <span className="presence-kicker">Appel et pointage</span>
          <h1>Gestion des présences</h1>
          <p>{isTeacher ? "Faites l’appel, affichez le QR code aux élèves et appliquez les justificatifs acceptés." : isDirection ? "Ouvrez une liste d’appel ou choisissez une séance en cours pour saisir les statuts." : "Pointez votre présence en scannant le QR code affiché en classe."}</p>
        </div>
        <div className="presence-user"><span className="presence-user-dot" />{user.name}</div>
      </header>

      {error && <div className="presence-alert presence-alert--error" role="alert"><FiX />{error}</div>}
      {message && <div className="presence-alert presence-alert--success" role="status"><FiCheckCircle />{message}</div>}

      {canManageAttendance ? (
        <div className="presence-grid">
          <section className="presence-card presence-open-card">
            <div className="presence-card-icon"><FiClock /></div>
            <span className="presence-card-eyebrow">{isTeacher ? "Espace enseignant" : "Espace direction"}</span>
            <h2>{isTeacher ? "Ouvrir une séance" : "Saisir les présences"}</h2>
            <p>{isTeacher ? "Choisissez le cours : une liste d’appel et un QR code seront préparés pour cette séance." : "Choisissez un cours pour ouvrir la liste d’appel, ou reprenez une séance déjà ouverte."}</p>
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
                {busy ? "Ouverture…" : isTeacher ? "Ouvrir la présence" : "Ouvrir la liste"}
              </button>
            </form>
            {isDirection && <div className="presence-session-picker"><label htmlFor="direction-session">Séance déjà ouverte</label><select id="direction-session" value={session?.status === "open" ? String(session.id) : ""} onChange={(event) => setSession(openSessions.find((item) => String(item.id) === event.target.value) || null)}><option value="">Choisir une séance…</option>{openSessions.map((item) => <option key={item.id} value={item.id}>{item.schedule?.course?.name || "Cours"} · {item.schedule?.school_class?.name || "Classe"} · {item.session_date}</option>)}</select>{!openSessions.length && <span className="presence-hint">Aucune autre séance ouverte pour le moment.</span>}</div>}
            {isTeacher && <div className="presence-session-picker"><label htmlFor="teacher-history">Séance clôturée</label><select id="teacher-history" value={session?.status === "closed" ? String(session.id) : ""} onChange={(event) => { const selected = closedSessions.find((item) => String(item.id) === event.target.value) || null; setSession(selected); setManualStatuses({}); }}><option value="">Choisir une séance à régulariser…</option>{closedSessions.map((item) => <option key={item.id} value={item.id}>{item.schedule?.course?.name || "Cours"} · {item.schedule?.school_class?.name || "Classe"} · {item.session_date}</option>)}</select></div>}
            {isTeacher && <section className="presence-approved-requests"><div className="presence-approved-heading"><h3>Permissions et justifications acceptées</h3><button className="presence-icon-button" type="button" onClick={loadApprovedRequests} disabled={approvedLoading} aria-label="Actualiser les demandes acceptées"><FiRefreshCw /></button></div>{approvedLoading && !approvedRequests.length ? <p>Chargement des demandes acceptées…</p> : approvedRequests.length ? <ul>{approvedRequests.map((request) => <li key={request.id}><strong>{request.student?.first_name} {request.student?.last_name}</strong><span>{request.type === "permission" ? "Permission" : "Justification"}{request.start_date ? ` · ${request.start_date}${request.end_date && request.end_date !== request.start_date ? ` au ${request.end_date}` : ""}` : ""}</span></li>)}</ul> : <p>Aucune demande acceptée ne concerne vos classes pour le moment.</p>}</section>}
          </section>

          <section className={`presence-card presence-qr-card${session ? " is-active" : ""}`}>
            {session ? (
              <>
                <span className="presence-card-eyebrow">{session.status === "closed" ? "Séance clôturée" : "Séance ouverte"}</span>
                <h2>{isTeacher && session.status === "open" ? "Faites scanner ce code" : "Liste de présence"}</h2>
                {isTeacher && session.status === "open" ? <>
                  <div className="presence-qr-frame">{qrImage ? <img src={qrImage} alt="Code QR de présence à présenter aux élèves" /> : <div className="presence-qr-loading"><FiRefreshCw />Préparation du QR code…</div>}</div>
                  <p className="presence-qr-caption">Ce code est lié à cette séance et sera désactivé à sa clôture.</p>
                  {session.qr_token && <div className="presence-uuid"><span>UUID de la séance</span><code>{session.qr_token}</code><button className="presence-button presence-button--small" type="button" onClick={async () => { try { await navigator.clipboard.writeText(session.qr_token); setUuidCopied(true); window.setTimeout(() => setUuidCopied(false), 1800); } catch { setError("La copie automatique a échoué. Sélectionnez et copiez l’UUID affiché."); } }}>{uuidCopied ? <FiCheckCircle /> : <FiCopy />}{uuidCopied ? "Copié" : "Copier l’UUID"}</button></div>}
                  <button className="presence-button presence-button--outline" type="button" onClick={closeAttendance} disabled={busy}>{busy ? "Clôture…" : "Clôturer la séance"}</button>
                </> : <p className="presence-qr-caption">{session.schedule?.course?.name || "Cours"} · {session.schedule?.school_class?.name || "Classe"} · {session.session_date}</p>}
                {!!session.attendances?.length && <div className="presence-attendance-list">
                  <h3>Liste de la classe</h3>
                  {session.attendances.map((attendance) => session.status === "closed" ? <div className="presence-attendance-row presence-attendance-row--closed" key={attendance.id}>
                    <span>{attendance.student?.first_name} {attendance.student?.last_name}<small>{({ present: "Présent", absent: "Absent", late: "En retard", excused: "Justifié" })[attendance.status] || attendance.status}</small></span>
                    {isTeacher && ["absent", "excused"].includes(attendance.status) && approvedRequests.some((request) => requestMatchesAttendance(request, attendance, session)) && <button className="presence-button presence-button--small" type="button" onClick={(event) => markStudent(event, attendance, "excused")} disabled={busy || attendance.status === "excused"}>{attendance.status === "excused" ? "Déjà justifié" : "Marquer justifié"}</button>}
                  </div> : <form className="presence-attendance-row" key={attendance.id} onSubmit={(event) => markStudent(event, attendance)}>
                    <span>{attendance.student?.first_name} {attendance.student?.last_name}</span>
                    <select value={manualStatuses[attendance.student_id] || attendance.status} onChange={(event) => setManualStatuses({ ...manualStatuses, [attendance.student_id]: event.target.value })} aria-label={`Statut de ${attendance.student?.first_name || "l’élève"}`}><option value="present">Présent</option><option value="absent">Absent</option><option value="late">En retard</option><option value="excused">Justifié</option></select>
                    <button className="presence-button presence-button--small" type="submit" disabled={busy}>Enregistrer</button>
                  </form>)}
                </div>}
              </>
            ) : (
              <div className="presence-qr-placeholder">
                <div className="presence-qr-placeholder-icon"><FiCamera /></div>
                <h2>{isTeacher ? "Votre QR code apparaîtra ici" : "Choisissez une séance"}</h2>
                <p>{isTeacher ? "Ouvrez une séance pour générer le code unique à afficher en classe." : "Sélectionnez ou ouvrez une séance pour afficher sa liste d’appel."}</p>
              </div>
            )}
          </section>
        </div>
      ) : (
        <section className="presence-card presence-student-card">
          <div className="presence-scan-copy">
            <div className="presence-card-icon"><FiCamera /></div>
            <span className="presence-card-eyebrow">Espace élève</span>
            <h2>Pointer ma présence</h2>
            <p>Scannez le QR code de votre enseignant ou saisissez l’UUID de la séance. Le pointage est associé à votre compte.</p>
            <button className="presence-button" type="button" onClick={() => { setError(""); setScanning((value) => !value); }}>
              <FiCamera />{scanning ? "Arrêter la caméra" : "Ouvrir la caméra"}
            </button>
          </div>
          <div className="presence-scanner-wrap">
            {scanning ? <video ref={videoRef} className="presence-video" autoPlay playsInline muted aria-label="Aperçu de la caméra pour scanner le QR code" /> : <div className="presence-camera-placeholder"><FiCamera /><span>L’aperçu caméra s’affichera ici</span></div>}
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
