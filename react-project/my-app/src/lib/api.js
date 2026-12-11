const configuredApiUrl = import.meta.env.VITE_API_URL || "http://127.0.0.1:8000/api";

export const API_BASE_URL = configuredApiUrl.replace(/\/+$/, "").replace(/\/api$/i, "") + "/api";
export const AUTH_TOKEN_KEY = "presence.auth.token";
export const AUTH_USER_KEY = "presence.auth.user";

export function getStoredSession() {
  try {
    return {
      token: localStorage.getItem(AUTH_TOKEN_KEY),
      user: JSON.parse(localStorage.getItem(AUTH_USER_KEY) || "null"),
    };
  } catch {
    return { token: null, user: null };
  }
}

export function apiRequest(path, { token, ...options } = {}) {
  const isFormData = typeof FormData !== "undefined" && options.body instanceof FormData;
  return fetch(`${API_BASE_URL}${path}`, {
    ...options,
    headers: {
      Accept: "application/json",
      ...(options.body && !isFormData ? { "Content-Type": "application/json" } : {}),
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
      ...options.headers,
    },
  });
}

export function unwrapData(payload) {
  return payload?.data?.data ?? payload?.data ?? null;
}

export function unwrapCollection(payload) {
  const value = unwrapData(payload);
  return Array.isArray(value) ? value : [];
}

export async function responseMessage(response, fallback) {
  const payload = await response.json().catch(() => null);
  if (!response.ok) {
    const validationErrors = payload?.errors ?? payload?.data?.errors;
    const validationMessage = validationErrors ? Object.values(validationErrors).flat()[0] : null;
    throw new Error(validationMessage || payload?.message || fallback);
  }
  return payload;
}
