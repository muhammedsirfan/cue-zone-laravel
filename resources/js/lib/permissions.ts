export const Action = {
  Create: "create",
  Read: "read",
  Update: "update",
  Delete: "delete",
  Access: "access",
  Manage: "manage",
  Impersonate: "impersonate",
} as const;

export const Entity = {
  Roles: "roles",
  Users: "users",
  Backups: "backups",
  Notifications: "notifications",
  Devices: "devices",
  Dashboard: "dashboard",
  Settings: "settings",
  Audits: "audits",
  System: "system",
  Industries: "industries",
  Plans: "plans",
  Offers: "offers",
  Vendors: "vendors",
  Tickets: "tickets",
  VendorSetup: "vendor-setup",
} as const;

export const Panel = {
  Admin: "admin",
  Vendor: "vendor",
} as const;

export type Action = (typeof Action)[keyof typeof Action];
export type Entity = (typeof Entity)[keyof typeof Entity];
export type Panel = (typeof Panel)[keyof typeof Panel];
