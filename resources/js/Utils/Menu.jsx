import { usePage } from "@inertiajs/react";
import {
    IconArrowsExchange,
    IconBooks,
    IconBox,
    IconCategory,
    IconChartArrowsVertical,
    IconChartBar,
    IconChartBarPopular,
    IconChartInfographic,
    IconCirclePlus,
    IconClockHour6,
    IconClipboardCheck,
    IconCreditCard,
    IconCrown,
    IconFileCertificate,
    IconFileDescription,
    IconFolder,
    IconGift,
    IconLayout2,
    IconBuildingStore,
    IconSchool,
    IconShoppingCart,
    IconTable,
    IconToolsKitchen2,
    IconCalendarEvent,
    IconUserBolt,
    IconUserShield,
    IconUserSquare,
    IconUsers,
    IconUsersPlus,
    IconFileInvoice,
    IconBuildingWarehouse,
    IconCurrencyDollar,
    IconWallet,
    IconFileSearch,
    IconTruckDelivery,
    IconTruckReturn,
    IconCalendarTime,
    IconSpeakerphone,
    IconTag,
} from "@tabler/icons-react";
import hasAnyPermission from "./Permission";
import useCapabilities from "./Capability";
import React from "react";

export default function Menu() {
    // define use page
    const { url } = usePage();
    const { hasCapability } = useCapabilities();

    // define menu navigations
    const menuNavigation = [
        {
            title: "Overview",
            details: [
                {
                    title: "Dashboard",
                    href: route("dashboard"),
                    active: url === "/dashboard" ? true : false, // Update comparison here
                    icon: <IconLayout2 size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["dashboard-access"]),
                },
            ],
        },
        {
            title: "Master Data",
            details: [
                {
                    title: "Kategori",
                    href: route("categories.index"),
                    capability: "core.catalog.manage",
                    active: url === "/dashboard/categories" ? true : false, // Update comparison here
                    icon: <IconFolder size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["categories-access"]),
                },
                {
                    title: "Produk",
                    href: route("products.index"),
                    capability: "core.catalog.manage",
                    active: url === "/dashboard/products" ? true : false, // Update comparison here
                    icon: <IconBox size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["products-access"]),
                },
                {
                    title: "Pelanggan",
                    href: route("customers.index"),
                    capability: "core.customer.manage",
                    active: url === "/dashboard/customers" ? true : false, // Update comparison here
                    icon: <IconUsersPlus size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["customers-access"]),
                },
                {
                    title: "Supplier",
                    href: route("suppliers.index"),
                    capability: "core.purchasing.manage",
                    active: url.startsWith("/dashboard/suppliers"),
                    icon: <IconBuildingWarehouse size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["suppliers-access"]),
                },
            ],
        },
        {
            title: "Sales",
            details: [
                {
                    title: "Transaksi",
                    href: route("transactions.index"),
                    capability: "core.pos.checkout",
                    active: url === "/dashboard/transactions" ? true : false, // Update comparison here
                    icon: <IconShoppingCart size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["transactions-access"]),
                },
                {
                    title: "Riwayat Transaksi",
                    href: route("transactions.history"),
                    capability: "core.pos.checkout",
                    active:
                        url === "/dashboard/transactions/history"
                            ? true
                            : false,
                    icon: <IconClockHour6 size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["transactions-access"]),
                },
                {
                    title: "Dapur",
                    href: route("kitchen.index"),
                    capability: "fnb.kitchen.manage",
                    active: url.startsWith("/dashboard/kitchen"),
                    icon: <IconToolsKitchen2 size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["kitchen-access"]),
                },
                {
                    title: "Reservasi",
                    href: route("reservations.index"),
                    capability: "fnb.reservation.manage",
                    active: url.startsWith("/dashboard/reservations"),
                    icon: <IconCalendarEvent size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["reservations-access"]),
                },
                {
                    title: "Retur Penjualan",
                    href: route("sales-returns.index"),
                    capability: ["core.pos.checkout", "core.returns.manage"],
                    active: url.startsWith("/dashboard/sales-returns"),
                    icon: <IconFileCertificate size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["sales-returns-access"]),
                },
                {
                    title: "Piutang",
                    href: route("receivables.index"),
                    capability: "core.customer.manage",
                    active: url.startsWith("/dashboard/receivables"),
                    icon: <IconFileInvoice size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["receivables-access"]),
                },
                {
                    title: "Aging & Pengingat",
                    href: route("aging.index"),
                    capability: "core.customer.manage",
                    active: url.startsWith("/dashboard/aging"),
                    icon: <IconChartBar size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["receivables-access"]),
                },
            ],
        },
        {
            title: "Inventory",
            details: [
                {
                    title: "Stock Opname",
                    href: route("stock-opnames.index"),
                    capability: "core.inventory.manage",
                    active: url.startsWith("/dashboard/stock-opnames"),
                    icon: <IconFileDescription size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["stock-opnames-access"]),
                },
                {
                    title: "Mutasi Stok",
                    href: route("stock-mutations.index"),
                    capability: "core.inventory.manage",
                    active: url.startsWith("/dashboard/stock-mutations"),
                    icon: (
                        <IconChartArrowsVertical size={20} strokeWidth={1.5} />
                    ),
                    permissions: hasAnyPermission(["stock-mutations-access"]),
                },
                {
                    title: "Transfer Stok",
                    href: route("stock-transfers.index"),
                    capability: "core.inventory.manage",
                    active: url.startsWith("/dashboard/stock-transfers"),
                    icon: <IconArrowsExchange size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["stock-transfers-access"]),
                },
                {
                    title: "Batch & Kedaluwarsa",
                    href: route("product-batches.index"),
                    capability: "core.inventory.manage",
                    active: url.startsWith("/dashboard/product-batches"),
                    icon: <IconCalendarTime size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["product-batches-access"]),
                },
            ],
        },
        {
            title: "Procurement",
            details: [
                {
                    title: "Purchase Order",
                    href: route("purchase-orders.index"),
                    capability: "core.purchasing.manage",
                    active: url.startsWith("/dashboard/purchase-orders"),
                    icon: <IconClipboardCheck size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["purchase-orders-access"]),
                },
                {
                    title: "Penerimaan Barang",
                    href: route("goods-receivings.index"),
                    capability: "core.inventory.manage",
                    active: url.startsWith("/dashboard/goods-receivings"),
                    icon: <IconTruckDelivery size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["goods-receivings-access"]),
                },
                {
                    title: "Retur Supplier",
                    href: route("supplier-returns.index"),
                    capability: "core.purchasing.manage",
                    active: url.startsWith("/dashboard/supplier-returns"),
                    icon: <IconTruckReturn size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["supplier-returns-access"]),
                },
                {
                    title: "Hutang Supplier",
                    href: route("payables.index"),
                    capability: "core.purchasing.manage",
                    active: url.startsWith("/dashboard/payables"),
                    icon: <IconCurrencyDollar size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["payables-access"]),
                },
            ],
        },
        {
            title: "CRM & Pricing",
            details: [
                {
                    title: "Member",
                    href: route("members.index"),
                    capability: "core.customer.manage",
                    active: url.startsWith("/dashboard/members"),
                    icon: <IconCrown size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["customers-access"]),
                },
                {
                    title: "Promo Harga",
                    href: route("pricing-rules.index"),
                    capability: "core.catalog.manage",
                    active: url.startsWith("/dashboard/pricing-rules"),
                    icon: <IconChartInfographic size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["pricing-rules-access"]),
                },
                {
                    title: "Daftar Harga",
                    href: route("price-lists.index"),
                    capability: "core.catalog.manage",
                    active: url.startsWith("/dashboard/price-lists"),
                    icon: <IconTag size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["price-lists-access"]),
                },
                {
                    title: "Modifier & Add-on",
                    href: route("modifier-groups.index"),
                    capability: "fnb.modifier.manage",
                    active: url.startsWith("/dashboard/modifier-groups"),
                    icon: <IconChartInfographic size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["modifiers-access"]),
                },
                {
                    title: "Voucher Customer",
                    href: route("customer-vouchers.index"),
                    capability: "core.customer.manage",
                    active: url.startsWith("/dashboard/customer-vouchers"),
                    icon: <IconCreditCard size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["customer-vouchers-access"]),
                },
                {
                    title: "Segment Customer",
                    href: route("customer-segments.index"),
                    capability: "core.customer.manage",
                    active: url.startsWith("/dashboard/customer-segments"),
                    icon: <IconUsers size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["customer-segments-access"]),
                },
                {
                    title: "Campaign CRM",
                    href: route("crm-campaigns.index"),
                    capability: "core.customer.manage",
                    active: url.startsWith("/dashboard/crm-campaigns"),
                    icon: <IconSpeakerphone size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["crm-campaigns-access"]),
                },
                {
                    title: "Reminder CRM",
                    href: route("crm-reminders.index"),
                    capability: "core.customer.manage",
                    active: url.startsWith("/dashboard/crm-reminders"),
                    icon: <IconClockHour6 size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["crm-reminders-access"]),
                },
            ],
        },
        {
            title: "Reports",
            details: [
                {
                    title: "Laporan Penjualan",
                    href: route("reports.sales.index"),
                    capability: ["core.pos.checkout", "core.reports.view"],
                    active: url.startsWith("/dashboard/reports/sales"),
                    icon: (
                        <IconChartArrowsVertical size={20} strokeWidth={1.5} />
                    ),
                    permissions: hasAnyPermission(["reports-access"]),
                },
                {
                    title: "Laporan Keuntungan",
                    href: route("reports.profits.index"),
                    capability: ["core.pos.checkout", "core.reports.view"],
                    active: url.startsWith("/dashboard/reports/profits"),
                    icon: <IconChartBarPopular size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["profits-access"]),
                },
                {
                    title: "Advanced Insights",
                    href: route("reports.insights.index"),
                    capability: ["core.pos.checkout", "core.reports.view"],
                    active: url.startsWith("/dashboard/reports/insights"),
                    icon: <IconChartBar size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["reports-access"]),
                },
                {
                    title: "Laporan Retail",
                    href: route("reports.retail.index"),
                    capability: "retail.reports.view",
                    active: url.startsWith("/dashboard/reports/retail"),
                    icon: <IconBuildingStore size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["retail-reports-access"]),
                },
            ],
        },
        {
            title: "Operations & Control",
            details: [
                {
                    title: "Shift Kasir",
                    href: route("cashier-shifts.index"),
                    capability: "core.pos.checkout",
                    active: url.startsWith("/dashboard/cashier-shifts"),
                    icon: <IconWallet size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["cashier-shifts-access"]),
                },
                {
                    title: "Outlet",
                    href: route("outlets.index"),
                    capability: "core.outlet.manage",
                    active: url.startsWith("/dashboard/outlets"),
                    icon: <IconBuildingStore size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["outlets-access"]),
                },
                {
                    title: "Audit Log",
                    href: route("audit-logs.index"),
                    capability: "core.reports.view",
                    active: url.startsWith("/dashboard/audit-logs"),
                    icon: <IconFileSearch size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["audit-logs-access"]),
                },
            ],
        },
        {
            title: "User Management",
            details: [
                {
                    title: "Hak Akses",
                    href: route("permissions.index"),
                    active: url === "/dashboard/permissions" ? true : false, // Update comparison here
                    icon: <IconUserBolt size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["permissions-access"]),
                },
                {
                    title: "Akses Group",
                    href: route("roles.index"),
                    active: url === "/dashboard/roles" ? true : false, // Update comparison here
                    icon: <IconUserShield size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["roles-access"]),
                },
                {
                    title: "Pengguna",
                    icon: <IconUsers size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["users-access"]),
                    subdetails: [
                        {
                            title: "Data Pengguna",
                            href: route("users.index"),
                            icon: <IconTable size={20} strokeWidth={1.5} />,
                            active: url === "/dashboard/users" ? true : false,
                            permissions: hasAnyPermission(["users-access"]),
                        },
                        {
                            title: "Tambah Data Pengguna",
                            href: route("users.create"),
                            icon: (
                                <IconCirclePlus size={20} strokeWidth={1.5} />
                            ),
                            active:
                                url === "/dashboard/users/create"
                                    ? true
                                    : false,
                            permissions: hasAnyPermission(["users-create"]),
                        },
                    ],
                },
            ],
        },
        {
            title: "Pengaturan",
            details: [
                {
                    title: "Payment Gateway",
                    href: route("settings.payments.edit"),
                    capability: "core.pos.checkout",
                    active: url === "/dashboard/settings/payments",
                    icon: <IconCreditCard size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["payment-settings-access"]),
                },
                {
                    title: "Profil Toko",
                    href: route("settings.store"),
                    active: url === "/dashboard/settings/store",
                    icon: <IconBuildingStore size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["dashboard-access"]),
                },
                {
                    title: "Rekening Bank",
                    href: route("settings.bank-accounts.index"),
                    capability: "core.pos.checkout",
                    active: url === "/dashboard/settings/bank-accounts",
                    icon: <IconCreditCard size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["payment-settings-access"]),
                },
                {
                    title: "Loyalty",
                    href: route("settings.loyalty"),
                    active: url === "/dashboard/settings/loyalty",
                    icon: <IconGift size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["dashboard-access"]),
                },
                {
                    title: "Target Penjualan",
                    href: route("settings.target"),
                    active: url === "/dashboard/settings/target",
                    icon: <IconChartInfographic size={20} strokeWidth={1.5} />,
                    permissions: hasAnyPermission(["dashboard-access"]),
                },
            ],
        },
    ];

    // ADR-0003: an item is shown only when the user has the permission AND the tenant
    // has every capability it needs (super-admin bypasses permissions, not capabilities).
    const allowed = (item) => {
        const required = [].concat(item.capability ?? []);
        return item.permissions === true && required.every(hasCapability);
    };

    return menuNavigation.map((section) => ({
        ...section,
        details: section.details.map((detail) => ({
            ...detail,
            permissions: allowed(detail),
            ...(detail.subdetails
                ? {
                      subdetails: detail.subdetails.map((sub) => ({
                          ...sub,
                          permissions: allowed(sub),
                      })),
                  }
                : {}),
        })),
    }));
}
