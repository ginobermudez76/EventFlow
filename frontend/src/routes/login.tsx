import { useState } from 'react'
import { createFileRoute, Link, useRouter } from '@tanstack/react-router'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { login } from '../features/identity/services/auth'
import { loginSchema, type LoginFormValues } from '../features/identity/schemas/auth'
import { useAuth } from '../app/providers/auth'
import { ApiError } from '../shared/api/client'
import { Logo } from '../app/layouts/PublicLayout'
import { Button } from '../shared/components/ui/button'
import { Field, TextInput } from '../shared/components/ui/field'

interface LoginSearch {
  next?: string
}

export const Route = createFileRoute('/login')({
  validateSearch: (search: Record<string, unknown>): LoginSearch => ({
    next: typeof search.next === 'string' ? search.next : undefined,
  }),
  component: LoginPage,
})

function LoginPage() {
  const { next } = Route.useSearch()
  const { signIn } = useAuth()
  const router = useRouter()
  const [serverError, setServerError] = useState('')
  const [showPassword, setShowPassword] = useState(false)

  const {
    register,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<LoginFormValues>({ resolver: zodResolver(loginSchema) })

  const onSubmit = handleSubmit(async (values) => {
    setServerError('')
    try {
      const data = await login(values)
      signIn({ user: data.user, token: data.token, memberships: data.memberships, global_role: data.global_role })
      router.history.push(next || '/my/reservations')
    } catch (err) {
      setServerError(err instanceof ApiError ? err.problem.detail : 'No pudimos iniciar sesión. Intenta nuevamente.')
    }
  })

  return (
    <main className="auth-main">
      <div className="mx-auto grid w-full max-w-[440px] gap-5">
        <div className="flex justify-center">
          <Logo />
        </div>
        <Link to="/events" className="font-semibold text-primary">
          ← Volver a eventos
        </Link>
        <div className="surface p-6 sm:p-8">
          <h1>Inicia sesión en EventFlow</h1>
          <form className="mt-6 grid gap-4" onSubmit={onSubmit} noValidate>
            <Field label="Correo electrónico" error={errors.email?.message}>
              <TextInput type="email" autoComplete="email" {...register('email')} />
            </Field>
            <Field label="Contraseña" error={errors.password?.message}>
              <TextInput type={showPassword ? 'text' : 'password'} autoComplete="current-password" {...register('password')} />
            </Field>
            <button
              type="button"
              onClick={() => setShowPassword(!showPassword)}
              aria-pressed={showPassword}
              className="justify-self-start text-primary"
            >
              {showPassword ? 'Ocultar' : 'Mostrar'} contraseña
            </button>
            {serverError && (
              <p role="alert" className="rounded-lg bg-[#fef0ef] p-3 text-[#b42318]">
                {serverError}
              </p>
            )}
            <Button type="submit" disabled={isSubmitting}>
              {isSubmitting ? 'Ingresando…' : 'Iniciar sesión'}
            </Button>
          </form>
          <p className="mt-6 text-center text-muted">
            ¿No tienes cuenta?{' '}
            <Link
              to="/register"
              search={next ? { next } : {}}
              className="font-semibold text-primary"
            >
              Crear cuenta
            </Link>
          </p>
        </div>
      </div>
    </main>
  )
}
