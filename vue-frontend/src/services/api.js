const API_BASE_URL = import.meta.env.VITE_API_BASE_URL || '/api';

let token = localStorage.getItem('leave_api_token') || '';

export function setToken(nextToken) {
  token = nextToken || '';
  if (token) {
    localStorage.setItem('leave_api_token', token);
  } else {
    localStorage.removeItem('leave_api_token');
  }
}

export function getToken() {
  return token;
}

export async function api(path, options = {}) {
  const isFormData = options.body instanceof FormData;
  const response = await fetch(`${API_BASE_URL}${path}`, {
    ...options,
    headers: {
      Accept: 'application/json',
      ...(isFormData ? {} : { 'Content-Type': 'application/json' }),
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
      ...(options.headers || {})
    }
  });

  if (!response.ok) {
    const errorPayload = await response.json().catch(() => ({}));
    throw new Error(errorPayload.message || errorPayload.error || 'API request failed');
  }

  return response.json();
}

export function exportUrl(path) {
  return `${API_BASE_URL}${path}`;
}

export async function fetchBlob(path) {
  const response = await fetch(`${API_BASE_URL}${path}`, {
    headers: {
      ...(token ? { Authorization: `Bearer ${token}` } : {})
    }
  });

  if (!response.ok) {
    throw new Error('File preview failed');
  }

  return response.blob();
}

export async function download(path, filename) {
  const response = await fetch(`${API_BASE_URL}${path}`, {
    headers: {
      ...(token ? { Authorization: `Bearer ${token}` } : {})
    }
  });

  if (!response.ok) {
    throw new Error('Download failed');
  }

  const blob = await response.blob();
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = filename;
  link.click();
  URL.revokeObjectURL(url);
}
