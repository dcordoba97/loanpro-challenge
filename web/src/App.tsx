import { useState } from 'react'

import { LogHistory } from '@/components/LogHistory'
import { MessageForm } from '@/components/MessageForm'

function App() {
  const [refreshKey, setRefreshKey] = useState(0)

  return (
    <main
      style={{
        maxWidth: 960,
        margin: '2rem auto',
        padding: '0 1rem',
        display: 'flex',
        flexDirection: 'column',
        gap: '1.5rem',
        fontFamily: 'system-ui, -apple-system, sans-serif',
      }}
    >
      <h1>LoanPro Notification System</h1>
      <MessageForm onSubmitted={() => setRefreshKey((k) => k + 1)} />
      <LogHistory refreshKey={refreshKey} />
    </main>
  )
}

export default App
