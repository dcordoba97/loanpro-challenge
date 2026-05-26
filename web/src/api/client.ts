import { endpoints } from './endpoints'
import type {
  Category,
  Channel,
  CreatedMessage,
  Envelope,
  LogPage,
  SendMessageRequest,
  ValidationErrorBody,
} from './types'

/**
 * Typed fetch client for the Laravel notification API.
 *
 * - One module-level base URL read from VITE_API_BASE_URL (with a localhost
 *   fallback for the default `php artisan serve` config).
 * - Each method returns the parsed JSON body — envelope unwrapping is left to
 *   callers so error/loading state stays explicit at the component layer.
 * - Non-2xx responses throw an ApiError carrying the parsed body so callers
 *   can branch on validation vs. server failures.
 */

const BASE_URL: string =
  import.meta.env.VITE_API_BASE_URL ?? 'http://localhost:8000/api'

export class ApiError extends Error {
  readonly status: number
  readonly body: unknown

  constructor(status: number, body: unknown, message: string) {
    super(message)
    this.name = 'ApiError'
    this.status = status
    this.body = body
  }
}

/** Type guard for Laravel's 422 validation error body. */
export function isValidationError(
  error: unknown,
): error is ApiError & { body: ValidationErrorBody } {
  if (!(error instanceof ApiError) || error.status !== 422) {
    return false
  }
  const body = error.body
  return (
    typeof body === 'object' &&
    body !== null &&
    'errors' in body &&
    typeof (body as { errors: unknown }).errors === 'object'
  )
}

async function request<T>(path: string, init?: RequestInit): Promise<T> {
  const response = await fetch(`${BASE_URL}${path}`, {
    ...init,
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      ...(init?.headers ?? {}),
    },
  })

  const text = await response.text()
  let body: unknown = null
  if (text !== '') {
    try {
      body = JSON.parse(text)
    } catch {
      throw new ApiError(
        response.status,
        text,
        `Invalid JSON response from ${path}`,
      )
    }
  }

  if (!response.ok) {
    throw new ApiError(
      response.status,
      body,
      `${response.status} ${response.statusText}`,
    )
  }

  return body as T
}

export const api = {
  categories(): Promise<Envelope<Category[]>> {
    return request(endpoints.categories)
  },

  channels(): Promise<Envelope<Channel[]>> {
    return request(endpoints.channels)
  },

  sendMessage(input: SendMessageRequest): Promise<Envelope<CreatedMessage>> {
    return request(endpoints.messages, {
      method: 'POST',
      body: JSON.stringify(input),
    })
  },

  logs(params?: { limit?: number; cursor?: string | null }): Promise<LogPage> {
    const search = new URLSearchParams()
    if (params?.limit !== undefined) {
      search.set('limit', String(params.limit))
    }
    if (params?.cursor) {
      search.set('cursor', params.cursor)
    }
    const qs = search.toString()
    return request(qs === '' ? endpoints.logs : `${endpoints.logs}?${qs}`)
  },
}
