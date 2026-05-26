import { useEffect, useState, type CSSProperties } from 'react'

import { ApiError, api } from '@/api/client'
import type { DeliveryStatus, NotificationLogEntry } from '@/api/types'

const PAGE_SIZE = 25

type LogHistoryProps = {
  /** Bump to trigger a re-fetch (e.g. after a new message is submitted). */
  refreshKey?: number
}

export function LogHistory({ refreshKey = 0 }: LogHistoryProps) {
  const [entries, setEntries] = useState<NotificationLogEntry[]>([])
  const [nextCursor, setNextCursor] = useState<string | null>(null)
  const [loading, setLoading] = useState<boolean>(false)
  const [loadingMore, setLoadingMore] = useState<boolean>(false)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => {
    let cancelled = false

    setLoading(true)
    setError(null)

    api
      .logs({ limit: PAGE_SIZE })
      .then((page) => {
        if (cancelled) return
        setEntries(page.data)
        setNextCursor(page.next_cursor)
      })
      .catch((e: unknown) => {
        if (cancelled) return
        setError(formatError(e))
      })
      .finally(() => {
        if (cancelled) return
        setLoading(false)
      })

    return () => {
      cancelled = true
    }
  }, [refreshKey])

  async function loadMore(): Promise<void> {
    if (nextCursor === null || loadingMore) {
      return
    }
    setLoadingMore(true)
    setError(null)
    try {
      const page = await api.logs({ limit: PAGE_SIZE, cursor: nextCursor })
      setEntries((prev) => [...prev, ...page.data])
      setNextCursor(page.next_cursor)
    } catch (e: unknown) {
      setError(formatError(e))
    } finally {
      setLoadingMore(false)
    }
  }

  return (
    <section aria-labelledby="log-history-title" style={sectionStyle}>
      <header style={headerStyle}>
        <h2 id="log-history-title" style={{ margin: 0 }}>
          Delivery log
        </h2>
        <small style={{ color: '#666' }}>
          {entries.length} row{entries.length === 1 ? '' : 's'}
          {nextCursor !== null ? '+' : ''}
        </small>
      </header>

      {error !== null && (
        <p role="alert" style={errorTextStyle}>
          {error}
        </p>
      )}

      {loading && entries.length === 0 ? (
        <p style={{ color: '#666' }}>Loading…</p>
      ) : entries.length === 0 && error === null ? (
        <p style={{ color: '#666' }}>
          No notifications yet. Submit a message above to populate this list.
        </p>
      ) : (
        <div style={{ overflowX: 'auto' }}>
          <table style={tableStyle}>
            <thead>
              <tr>
                <th style={thStyle}>When</th>
                <th style={thStyle}>User</th>
                <th style={thStyle}>Category</th>
                <th style={thStyle}>Channel</th>
                <th style={thStyle}>Status</th>
                <th style={thStyle}>Attempts</th>
                <th style={thStyle}>Error</th>
              </tr>
            </thead>
            <tbody>
              {entries.map((entry) => (
                <tr key={entry.id}>
                  <td style={tdStyle}>{formatTimestamp(entry.created_at)}</td>
                  <td style={tdStyle}>{entry.user.name}</td>
                  <td style={tdStyle}>{entry.message.category.slug}</td>
                  <td style={tdStyle}>{entry.channel.code}</td>
                  <td style={tdStyle}>
                    <StatusBadge status={entry.status} />
                  </td>
                  <td style={tdNumStyle}>{entry.attempts}</td>
                  <td style={tdStyle}>{entry.error ?? '—'}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      {nextCursor !== null && (
        <button
          type="button"
          onClick={loadMore}
          disabled={loadingMore}
          style={buttonStyle}
        >
          {loadingMore ? 'Loading…' : 'Load more'}
        </button>
      )}
    </section>
  )
}

function StatusBadge({ status }: { status: DeliveryStatus }) {
  const palette = STATUS_COLORS[status]
  return (
    <span
      style={{
        ...badgeStyle,
        backgroundColor: palette.bg,
        color: palette.fg,
      }}
    >
      {status}
    </span>
  )
}

const STATUS_COLORS: Record<DeliveryStatus, { bg: string; fg: string }> = {
  queued: { bg: '#eeeeee', fg: '#444444' },
  sent: { bg: '#e6f5ea', fg: '#0a7d0a' },
  failed: { bg: '#fbeaea', fg: '#b00020' },
}

function formatTimestamp(iso: string): string {
  const date = new Date(iso)
  return Number.isNaN(date.getTime()) ? iso : date.toLocaleString()
}

function formatError(e: unknown): string {
  if (e instanceof ApiError) {
    return `${e.status} ${e.message}`
  }
  if (e instanceof Error) {
    return e.message
  }
  return 'Failed to load logs'
}

const sectionStyle: CSSProperties = {
  display: 'flex',
  flexDirection: 'column',
  gap: '0.75rem',
  padding: '1rem',
  border: '1px solid #ddd',
  borderRadius: 8,
}

const headerStyle: CSSProperties = {
  display: 'flex',
  alignItems: 'baseline',
  justifyContent: 'space-between',
}

const tableStyle: CSSProperties = {
  width: '100%',
  borderCollapse: 'collapse',
  fontSize: '0.9rem',
}

const thStyle: CSSProperties = {
  textAlign: 'left',
  padding: '0.5rem 0.75rem',
  borderBottom: '1px solid #ddd',
  fontWeight: 600,
  whiteSpace: 'nowrap',
}

const tdStyle: CSSProperties = {
  padding: '0.5rem 0.75rem',
  borderBottom: '1px solid #f0f0f0',
  verticalAlign: 'top',
}

const tdNumStyle: CSSProperties = {
  ...tdStyle,
  textAlign: 'right',
  fontVariantNumeric: 'tabular-nums',
}

const badgeStyle: CSSProperties = {
  display: 'inline-block',
  padding: '0.125rem 0.5rem',
  borderRadius: 999,
  fontSize: '0.75rem',
  fontWeight: 600,
  textTransform: 'uppercase',
  letterSpacing: '0.05em',
}

const buttonStyle: CSSProperties = {
  alignSelf: 'flex-start',
  padding: '0.5rem 1rem',
  fontSize: '1rem',
  cursor: 'pointer',
}

const errorTextStyle: CSSProperties = {
  margin: 0,
  color: '#b00020',
}
