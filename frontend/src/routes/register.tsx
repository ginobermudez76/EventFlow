import { useState } from 'react'
import { createFileRoute, Link, useRouter } from '@tanstack/react-router'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { register as registerService } from '../features/identity/services/auth'
import { registerSchema, type RegisterFormValues } from '../features/identity/schemas/auth'
import { useAuth } from '../app/providers/auth'
import { ApiError } from '../shared/api/client'
import { Logo } from '../app/layouts/PublicLayout'
import { Button } from '../shared/components/ui/button'
import { Field, TextInput } from '../shared/components/ui/field'

interface RegisterSearch {
  next?: string
}

export const Route = createFileRoute('/register')({
  validateSearch: (search: Record<string, unknown>): RegisterSearch => ({
    next: typeof search.next === 'string' ? search.next : undefined,
  }),
  component: RegisterPage,
})

function RegisterPage() {
  const { next } = Route.useSearch()
  const { signIn } = useAuth()
  const router = useRouter()
  const [serverError, setServerError] = useState('')
  const [showPassword, setShowPassword] = useState(false)
  const [registered, setRegistered] = useState(false)

  const {
    register,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<RegisterFormValues>({ resolver: zodResolver(registerSchema) })

  const onSubmit = handleSubmit(async (values) => {
    setServerError('')
    try {
      const data = await registerService({
        first_name: values.first_name,
        last_name: values.last_name,
        email: values.email,
        password: values.password,
        password_confirmation: values.password_confirmation,
      })
      signIn({ user: data.user, token: data.token, memberships: data.memberships, global_role: data.global_role })
      setRegistered(true)
      router.history.push(next || '/events')
    } catch (err) {
      if (err instanceof ApiError && err.fieldErrors.email) {
        // Los errores de campo se muestran junto al formulario.
      }
      setServerError(err instanceof ApiError ? err.problem.detail : 'No pudimos crear la cuenta. Intenta nuevamente.')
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
          <h1>Crear cuenta</h1>
          <p className="mt-3 text-muted">Reserva cupos para eventos y consulta tus propias reservas.</p>
          {registered && (
            <p role="status" className="mt-4 rounded-lg bg-[#e6f5ee] p-3 text-[#106147]">
              Cuenta creada correctamente.
            </p>
          )}
          <form className="mt-6 grid gap-4" onSubmit={onSubmit} noValidate>
            <div className="grid gap-4 sm:grid-cols-2">
              <Field label="Nombre" error={errors.first_name?.message}>
                <TextInput autoComplete="given-name" {...register('first_name')} />
              </Field>
              <Field label="Apellido" error={errors.last_name?.message}>
                <TextInput autoComplete="family-name" {...register('last_name')} />
              </Field>
            </div>
            <Field label="Correo electrónico" error={errors.email?.message}>
              <TextInput type="email" autoComplete="email" {...register('email')} />
            </Field>
            <Field label="Contraseña" error={errors.password?.message}>
              <TextInput type={showPassword ? 'text' : 'password'} autoComplete="new-password" {...register('password')} />
            </Field>
            <button
              type="button"
              onClick={() => setShowPassword(!showPassword)}
              aria-pressed={showPassword}
              className="justify-self-start text-primary"
            >
              {showPassword ? 'Ocultar' : 'Mostrar'} contraseña
            </button>
            <Field label="Confirmar contraseña" error={errors.password_confirmation?.message}>
              <TextInput type={showPassword ? 'text' : 'password'} autoComplete="new-password" {...register('password_confirmation')} />
            </Field>
            {serverError && (
              <p role="alert" className="rounded-lg bg-[#fef0ef] p-3 text-[#b42318]">
                {serverError}
              </p>
            )}
            <Button type="submit" disabled={isSubmitting}>
              {isSubmitting ? 'Creando cuenta…' : 'Crear cuenta'}
            </Button>
          </form>
          <p className="mt-6 text-center text-muted">
            ¿Ya tienes cuenta?{' '}
            <Link to="/login" search={next ? { next } : {}} className="font-semibold text-primary">
              Iniciar sesión
            </Link>
          </p>
        </div>
      </div>
    </main>
  )
}
