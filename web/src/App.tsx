import { MessageForm } from '@/components/MessageForm'

function App() {
  return (
    <main
      style={{
        maxWidth: 720,
        margin: '2rem auto',
        padding: '0 1rem',
        fontFamily: 'system-ui, -apple-system, sans-serif',
      }}
    >
      <h1>LoanPro Notification System</h1>
      <MessageForm />
    </main>
  )
}

export default App
