import { useCallback, useEffect, useRef, useState } from "react";
import { Link } from "react-router-dom";
import { FiBell, FiX } from "react-icons/fi";
import { apiRequest, getStoredSession, responseMessage } from "../lib/api";
import "./notification-watcher.scss";

const POLL_INTERVAL = 12000;

function playAlert(contextRef) {
  const AudioContextClass = window.AudioContext || window.webkitAudioContext;
  if (!AudioContextClass) return;
  try {
    if (!contextRef.current) contextRef.current = new AudioContextClass();
    const context = contextRef.current;
    if (context.state === "suspended") context.resume();
    const startAt = context.currentTime;
    [880, 1174].forEach((frequency, index) => {
      const oscillator = context.createOscillator();
      const gain = context.createGain();
      oscillator.type = "sine";
      oscillator.frequency.value = frequency;
      gain.gain.setValueAtTime(0.0001, startAt + index * 0.16);
      gain.gain.exponentialRampToValueAtTime(0.18, startAt + index * 0.16 + 0.025);
      gain.gain.exponentialRampToValueAtTime(0.0001, startAt + index * 0.16 + 0.14);
      oscillator.connect(gain);
      gain.connect(context.destination);
      oscillator.start(startAt + index * 0.16);
      oscillator.stop(startAt + index * 0.16 + 0.15);
    });
  } catch { /* Audio can be unavailable when the browser blocks playback. */ }
}

function NotificationWatcher() {
  const [session, setSession] = useState(getStoredSession);
  const [alert, setAlert] = useState(null);
  const knownIds = useRef(null);
  const audioContext = useRef(null);
  const dismissTimer = useRef(null);

  const dismiss = useCallback(() => {
    setAlert(null);
    if (dismissTimer.current) window.clearTimeout(dismissTimer.current);
  }, []);

  useEffect(() => {
    const syncSession = () => {
      setSession(getStoredSession());
      knownIds.current = null;
      dismiss();
    };
    window.addEventListener("presence-session-updated", syncSession);
    const prepareAudio = () => {
      const AudioContextClass = window.AudioContext || window.webkitAudioContext;
      if (AudioContextClass && !audioContext.current) {
        try { audioContext.current = new AudioContextClass(); } catch { /* Audio is optional. */ }
      }
      if (audioContext.current?.state === "suspended") audioContext.current.resume().catch(() => {});
    };
    window.addEventListener("pointerdown", prepareAudio, { passive: true });
    window.addEventListener("keydown", prepareAudio);
    return () => {
      window.removeEventListener("presence-session-updated", syncSession);
      window.removeEventListener("pointerdown", prepareAudio);
      window.removeEventListener("keydown", prepareAudio);
    };
  }, [dismiss]);

  useEffect(() => {
    if (!session.token) { knownIds.current = null; return undefined; }
    let active = true;
    let timeout;

    const poll = async () => {
      try {
        const response = await apiRequest("/notifications?status=all&per_page=10&page=1", { token: session.token });
        const payload = await responseMessage(response, "Impossible de vérifier les notifications.");
        if (!active) return;
        const items = Array.isArray(payload?.data) ? payload.data : [];
        const ids = items.map((item) => String(item.id));
        if (knownIds.current === null) {
          knownIds.current = new Set(ids);
        } else {
          const arrivals = items.filter((item) => !knownIds.current.has(String(item.id)));
          ids.forEach((id) => knownIds.current.add(id));
          if (arrivals.length) {
            const newest = arrivals[0];
            const data = newest.data || {};
            const nextAlert = { id: newest.id, title: data.title || "Nouvelle notification", message: data.message || "Une nouvelle information est disponible.", count: arrivals.length };
            setAlert(nextAlert);
            playAlert(audioContext);
            if (navigator.vibrate) navigator.vibrate([110, 60, 110]);
            window.dispatchEvent(new CustomEvent("presence-notification-received", { detail: { notification: newest, count: arrivals.length } }));
            if (document.hidden && "Notification" in window && Notification.permission === "granted") {
              try {
                const browserAlert = new Notification(nextAlert.title, { body: nextAlert.message, icon: "/favicon.svg", tag: `school-presence-${newest.id}` });
                browserAlert.onclick = () => { window.focus(); window.location.assign("/notifications"); };
              } catch { /* The in-app alert remains available if system alerts are blocked. */ }
            }
            if (dismissTimer.current) window.clearTimeout(dismissTimer.current);
            dismissTimer.current = window.setTimeout(() => setAlert(null), 9000);
          }
          knownIds.current = new Set([...knownIds.current].slice(-100));
        }
      } catch { /* Keep the app usable while the API is temporarily unavailable. */ }
      if (active) timeout = window.setTimeout(poll, POLL_INTERVAL);
    };

    poll();
    return () => { active = false; window.clearTimeout(timeout); };
  }, [session.token]);

  if (!alert) return null;
  return <aside className="notification-live-alert" role="status" aria-live="polite">
    <span className="notification-live-alert-icon"><FiBell /></span>
    <div className="notification-live-alert-copy"><strong>{alert.title}{alert.count > 1 ? ` (+${alert.count - 1})` : ""}</strong><p>{alert.message}</p><Link to="/notifications" onClick={dismiss}>Voir mes notifications</Link></div>
    <button type="button" aria-label="Fermer l’alerte" onClick={dismiss}><FiX /></button>
  </aside>;
}

export default NotificationWatcher;
