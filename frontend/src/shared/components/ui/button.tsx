import type { ButtonHTMLAttributes, ReactNode } from 'react'
import { Link, type LinkProps } from '@tanstack/react-router'

type Variant = 'primary' | 'secondary' | 'danger' | 'outline-red'

const classes: Record<Variant, string> = {
  primary: 'btn primary',
  secondary: 'btn secondary',
  danger: 'btn danger',
  'outline-red': 'btn outline-red',
}

interface CommonProps {
  children: ReactNode
  variant?: Variant
  className?: string
}

export function Button({
  children,
  variant = 'primary',
  className = '',
  ...rest
}: CommonProps & ButtonHTMLAttributes<HTMLButtonElement>) {
  return (
    <button type="button" className={`${classes[variant]} ${className}`} {...rest}>
      {children}
    </button>
  )
}

export function ButtonLink({
  children,
  variant = 'primary',
  className = '',
  ...rest
}: CommonProps & LinkProps) {
  return (
    <Link className={`${classes[variant]} ${className}`} {...rest}>
      {children}
    </Link>
  )
}
