import { describe, expect, it } from 'vitest'

const routeModules = import.meta.glob('../routes/_admin/organization/events/*.tsx')
const files = Object.keys(routeModules).map((p) => p.split('/').pop() ?? '')

describe('admin event sub-routes', () => {
  it('reservations, edit and attendance escape $eventId nesting so they render without an Outlet', () => {
    const wronglyNested = files.filter((f) => /^\$eventId\.(reservations|edit|attendance)\.tsx$/.test(f))
    expect(wronglyNested).toEqual([])

    for (const sub of ['reservations', 'edit', 'attendance']) {
      expect(files).toContain(`$eventId_.${sub}.tsx`)
    }
  })
})
