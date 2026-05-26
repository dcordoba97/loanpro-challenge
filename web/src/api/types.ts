/**
 * Mirrors the API DTOs returned by api/app/Http/Resources/* and the catalog
 * endpoints. Property names match the JSON response 1:1 (snake_case) so no
 * adapter layer is required.
 */

export type ChannelCode = 'sms' | 'email' | 'push'

export type DeliveryStatus = 'queued' | 'sent' | 'failed'

export type Category = {
  id: number
  slug: string
  name: string
}

export type Channel = {
  id: number
  code: ChannelCode
  name: string
}

/** POST /api/messages request body. */
export type SendMessageRequest = {
  category_id: number
  body: string
}

/** POST /api/messages 201 payload (inside the `data` envelope). */
export type CreatedMessage = {
  id: number
  category_id: number
  body: string
  created_at: string
  queued_attempts: number
}

/** One row of GET /api/logs (matches NotificationLogResource). */
export type NotificationLogEntry = {
  id: number
  message: {
    id: number
    body: string
    category: {
      id: number
      slug: string
    }
  }
  user: {
    id: number
    name: string
  }
  channel: {
    code: ChannelCode
  }
  status: DeliveryStatus
  attempts: number
  error: string | null
  sent_at: string | null
  created_at: string
}

/** Standard `{ data: T }` envelope used by the catalog and message endpoints. */
export type Envelope<T> = {
  data: T
}

/** GET /api/logs paginated response shape. */
export type LogPage = {
  data: NotificationLogEntry[]
  next_cursor: string | null
}

/** Laravel 422 validation error body. */
export type ValidationErrorBody = {
  message: string
  errors: Record<string, string[]>
}
