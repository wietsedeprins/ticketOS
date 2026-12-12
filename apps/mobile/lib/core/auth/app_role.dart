/// Roles supported by the single TicketOS app (PRD §4.14). Navigation is
/// capability-driven: the server decides which roles a user holds per
/// organization/event (Sprint 1+); the app only adapts its UI.
enum AppRole {
  visitor,
  scanner,
  eventStaff,
  leadSupervisor,
  eventManager,
  organizer,
  platformAdmin,
}
