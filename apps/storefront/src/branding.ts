import type { StorefrontBranding } from '@ticketos/shared'

const HEX = /^#[0-9a-fA-F]{6}$/

/**
 * Organizer branding only reaches the page as validated CSS custom
 * properties (#rrggbb); no organizer HTML or CSS is ever injected.
 */
export function brandingStyle(branding: StorefrontBranding | null | undefined): Record<string, string> {
  const style: Record<string, string> = {}
  if (branding?.primary_color && HEX.test(branding.primary_color)) style['--shop-primary'] = branding.primary_color
  if (branding?.accent_color && HEX.test(branding.accent_color)) style['--shop-accent'] = branding.accent_color
  return style
}
