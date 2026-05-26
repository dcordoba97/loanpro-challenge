/**
 * API endpoint paths (relative to VITE_API_BASE_URL).
 *
 * Kept as a flat const map so callers can reference paths without typing the
 * literal strings, and so adding a new endpoint is a single line.
 */

export const endpoints = {
  categories: '/categories',
  channels: '/channels',
  messages: '/messages',
  logs: '/logs',
} as const
