import { useEffect, useState, type CSSProperties, type FormEvent } from 'react'

import { ApiError, api, isValidationError } from '@/api/client'
import type { Category, CreatedMessage } from '@/api/types'

const BODY_MAX = 2000

type MessageFormProps = {
  /** Fired after a successful POST so callers (e.g. log history) can refresh. */
  onSubmitted?: (result: CreatedMessage) => void
}

type FieldErrors = Record<string, string[]>

export function MessageForm({ onSubmitted }: MessageFormProps) {
  const [categories, setCategories] = useState<Category[]>([])
  const [categoriesLoading, setCategoriesLoading] = useState<boolean>(true)
  const [categoriesError, setCategoriesError] = useState<string | null>(null)
  const [categoryId, setCategoryId] = useState<string>('')
  const [body, setBody] = useState<string>('')
  const [submitting, setSubmitting] = useState<boolean>(false)
  const [errors, setErrors] = useState<FieldErrors>({})
  const [generalError, setGeneralError] = useState<string | null>(null)
  const [lastResult, setLastResult] = useState<CreatedMessage | null>(null)

  useEffect(() => {
    let cancelled = false

    api
      .categories()
      .then(({ data }) => {
        if (!cancelled) {
          setCategories(data)
          setCategoriesLoading(false)
        }
      })
      .catch((e: unknown) => {
        if (cancelled) return
        const message = e instanceof Error ? e.message : 'Failed to load categories'
        setCategoriesError(message)
        setCategoriesLoading(false)
      })

    return () => {
      cancelled = true
    }
  }, [])

  function clientValidate(): FieldErrors {
    const next: FieldErrors = {}
    if (categoryId === '') {
      next.category_id = ['Please select a category.']
    }
    const trimmed = body.trim()
    if (trimmed === '') {
      next.body = ['Message body is required.']
    } else if (body.length > BODY_MAX) {
      next.body = [`Message body must be at most ${BODY_MAX} characters.`]
    }
    return next
  }

  async function handleSubmit(event: FormEvent<HTMLFormElement>): Promise<void> {
    event.preventDefault()
    setGeneralError(null)
    setLastResult(null)

    const localErrors = clientValidate()
    if (Object.keys(localErrors).length > 0) {
      setErrors(localErrors)
      return
    }

    setErrors({})
    setSubmitting(true)
    try {
      const response = await api.sendMessage({
        category_id: Number(categoryId),
        body: body.trim(),
      })
      setLastResult(response.data)
      setBody('')
      onSubmitted?.(response.data)
    } catch (e: unknown) {
      if (isValidationError(e)) {
        setErrors(e.body.errors)
      } else if (e instanceof ApiError) {
        setGeneralError(`${e.status} ${e.message}`)
      } else if (e instanceof Error) {
        setGeneralError(e.message)
      } else {
        setGeneralError('Submission failed')
      }
    } finally {
      setSubmitting(false)
    }
  }

  const fieldErrorOf = (key: string): string | null => {
    const list = errors[key]
    return list && list.length > 0 ? list.join(' ') : null
  }

  return (
    <form
      onSubmit={handleSubmit}
      noValidate
      aria-label="Send notification"
      style={formStyle}
    >
      <h2 style={{ margin: 0 }}>Send notification</h2>

      {categoriesError !== null && (
        <p role="alert" style={errorTextStyle}>
          {categoriesError}
        </p>
      )}

      <div style={fieldGroupStyle}>
        <label htmlFor="message-category" style={labelStyle}>
          Category
        </label>
        <select
          id="message-category"
          name="category_id"
          value={categoryId}
          onChange={(e) => setCategoryId(e.target.value)}
          disabled={submitting || categoriesLoading || categories.length === 0}
          aria-invalid={fieldErrorOf('category_id') !== null}
          aria-describedby={fieldErrorOf('category_id') !== null ? 'message-category-error' : undefined}
          style={inputStyle}
        >
          <option value="">
            {categoriesLoading ? 'Loading categories…' : 'Select a category…'}
          </option>
          {categories.map((c) => (
            <option key={c.id} value={String(c.id)}>
              {c.name}
            </option>
          ))}
        </select>
        {fieldErrorOf('category_id') !== null && (
          <p id="message-category-error" role="alert" style={errorTextStyle}>
            {fieldErrorOf('category_id')}
          </p>
        )}
      </div>

      <div style={fieldGroupStyle}>
        <label htmlFor="message-body" style={labelStyle}>
          Message
        </label>
        <textarea
          id="message-body"
          name="body"
          rows={4}
          maxLength={BODY_MAX}
          value={body}
          onChange={(e) => setBody(e.target.value)}
          disabled={submitting}
          aria-invalid={fieldErrorOf('body') !== null}
          aria-describedby={fieldErrorOf('body') !== null ? 'message-body-error' : undefined}
          style={{ ...inputStyle, fontFamily: 'inherit', resize: 'vertical' }}
        />
        <small style={counterStyle}>
          {body.length} / {BODY_MAX}
        </small>
        {fieldErrorOf('body') !== null && (
          <p id="message-body-error" role="alert" style={errorTextStyle}>
            {fieldErrorOf('body')}
          </p>
        )}
      </div>

      <button
        type="submit"
        disabled={submitting || categoriesLoading || categories.length === 0}
        style={buttonStyle}
      >
        {submitting ? 'Sending…' : 'Send'}
      </button>

      {generalError !== null && (
        <p role="alert" style={errorTextStyle}>
          {generalError}
        </p>
      )}

      {lastResult !== null && (
        <p role="status" style={successTextStyle}>
          Message #{lastResult.id} queued — {lastResult.queued_attempts} attempt
          {lastResult.queued_attempts === 1 ? '' : 's'} dispatched.
        </p>
      )}
    </form>
  )
}

const formStyle: CSSProperties = {
  display: 'flex',
  flexDirection: 'column',
  gap: '0.75rem',
  padding: '1rem',
  border: '1px solid #ddd',
  borderRadius: 8,
}

const fieldGroupStyle: CSSProperties = {
  display: 'flex',
  flexDirection: 'column',
  gap: '0.25rem',
}

const labelStyle: CSSProperties = {
  fontWeight: 600,
}

const inputStyle: CSSProperties = {
  padding: '0.5rem',
  fontSize: '1rem',
  border: '1px solid #bbb',
  borderRadius: 4,
}

const buttonStyle: CSSProperties = {
  padding: '0.5rem 1rem',
  fontSize: '1rem',
  cursor: 'pointer',
  alignSelf: 'flex-start',
}

const counterStyle: CSSProperties = {
  alignSelf: 'flex-end',
  color: '#666',
}

const errorTextStyle: CSSProperties = {
  margin: 0,
  color: '#b00020',
}

const successTextStyle: CSSProperties = {
  margin: 0,
  color: '#0a7d0a',
}
