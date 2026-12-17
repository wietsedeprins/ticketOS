/**
 * Order access tokens live in sessionStorage only: they disappear with the
 * tab and are never written to localStorage (CLAUDE.md §15). A buyer on
 * another device uses the link in the confirmation e-mail instead.
 */
const PREFIX = 'ticketos.order.'

export function saveOrderToken(orderId: string, token: string): void {
  try {
    sessionStorage.setItem(PREFIX + orderId, token)
  } catch {
    // Storage disabled (private mode): the order page then asks for the e-mail link.
  }
}

export function orderToken(orderId: string): string | null {
  try {
    return sessionStorage.getItem(PREFIX + orderId)
  } catch {
    return null
  }
}
