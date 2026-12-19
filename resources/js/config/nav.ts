import {
  Building2,
  ChartColumn,
  ClipboardList,
  Factory,
  FileSliders,
  LayoutGrid,
  Package,
  Palette,
  Percent,
  PhoneCall,
  ShieldCheck,
  UserCog,
  Users,
  Wallet,
} from "lucide-react";
import industries from "@/generated/routes/admin/industries";
import offers from "@/generated/routes/admin/offers";
import plans from "@/generated/routes/admin/plans";
import vendors from "@/generated/routes/admin/vendors";
import {
  subscription,
  dashboard as vendorDashboard,
} from "@/generated/routes/vendor";
import vendorCallbacks from "@/generated/routes/vendor/callbacks";
import vendorCustomers from "@/generated/routes/vendor/customers";
import vendorReports from "@/generated/routes/vendor/reports";
import vendorRoles from "@/generated/routes/vendor/roles";
import vendorSettings from "@/generated/routes/vendor/settings";
import vendorStaff from "@/generated/routes/vendor/staff";
import vendorServiceTypes from "@/generated/routes/vendor/service-types";
import tickets from "@/generated/routes/vendor/tickets";
import { foundationAdminNav } from "@/lib/foundation-nav";
import { Action, Entity } from "@/lib/permissions";
import type { NavConfig } from "@/types";

/**
 * This project's navigation, per panel.
 *
 * The starter's own admin entries come from `foundationAdminNav`; add your own
 * items around them.
 */
export const Configs: NavConfig = {
  navByPanel: {
    admin: [
      foundationAdminNav.dashboard,
      {
        create: vendors.create(),
        createLabel: "Onboard vendor",
        group: "ui.nav.platform",
        href: vendors.index(),
        icon: Building2,
        permission: Entity.Vendors,
        title: "ui.nav.vendors",
      },
      {
        group: "ui.nav.platform",
        href: plans.index(),
        icon: Package,
        permission: Entity.Plans,
        title: "ui.nav.plans",
      },
      {
        group: "ui.nav.platform",
        href: offers.index(),
        icon: Percent,
        permission: Entity.Offers,
        title: "ui.nav.offers",
      },
      {
        group: "ui.nav.platform",
        href: industries.index(),
        icon: Factory,
        permission: Entity.Industries,
        title: "ui.nav.industries",
      },
      ...foundationAdminNav.engagement,
      ...foundationAdminNav.accessControl,
      foundationAdminNav.settings,
    ],
    vendor: [
      {
        action: Action.Access,
        href: vendorDashboard(),
        icon: LayoutGrid,
        permission: Entity.Dashboard,
        title: "ui.nav.dashboard",
      },
      {
        action: Action.Access,
        href: tickets.index(),
        icon: ClipboardList,
        permission: Entity.Tickets,
        title: "ui.nav.tickets",
        vendorPermission: "tickets.view",
      },
      {
        action: Action.Access,
        href: vendorCallbacks.index(),
        icon: PhoneCall,
        permission: Entity.Tickets,
        title: "ui.nav.callbacks",
        vendorPermission: "tickets.view",
      },
      {
        action: Action.Access,
        href: vendorCustomers.index(),
        icon: Users,
        permission: Entity.Tickets,
        title: "ui.nav.customers",
        vendorPermission: "customers",
      },
      {
        action: Action.Manage,
        href: vendorReports.index(),
        icon: ChartColumn,
        permission: Entity.VendorSetup,
        title: "ui.nav.reports",
      },
      {
        action: Action.Manage,
        group: "ui.nav.shop_setup",
        href: vendorServiceTypes.index(),
        icon: FileSliders,
        permission: Entity.VendorSetup,
        title: "ui.nav.service_types",
      },
      {
        action: Action.Manage,
        group: "ui.nav.shop_setup",
        href: vendorStaff.index(),
        icon: UserCog,
        permission: Entity.VendorSetup,
        title: "ui.nav.staff",
      },
      {
        action: Action.Manage,
        group: "ui.nav.shop_setup",
        href: vendorRoles.index(),
        icon: ShieldCheck,
        permission: Entity.VendorSetup,
        title: "ui.nav.vendor_roles",
      },
      {
        action: Action.Manage,
        group: "ui.nav.shop_setup",
        href: vendorSettings.edit(),
        icon: Palette,
        permission: Entity.VendorSetup,
        title: "ui.nav.branding",
      },
      {
        action: Action.Manage,
        group: "ui.nav.shop_setup",
        href: subscription(),
        icon: Wallet,
        permission: Entity.VendorSetup,
        title: "ui.nav.my_subscription",
      },
      foundationAdminNav.settings,
    ],
  },
};
