import React from "react";
import DashboardLayout from "@/Layouts/DashboardLayout";
import { Head, Link, router } from "@inertiajs/react";
import Button from "@/Components/Dashboard/Button";
import Table from "@/Components/Dashboard/Table";
import Pagination from "@/Components/Dashboard/Pagination";
import { useAuthorization } from "@/Utils/authorization";
import {
    IconArrowsExchange,
    IconCirclePlus,
    IconEye,
    IconSearch,
} from "@tabler/icons-react";

const STATUS_LABELS = {
    draft: "Draft",
    in_transit: "Dalam Perjalanan",
    completed: "Selesai",
    cancelled: "Dibatalkan",
};

const STATUS_TONES = {
    draft: "bg-warning-100 text-warning-700 dark:bg-warning-950/40 dark:text-warning-400",
    in_transit:
        "bg-primary-100 text-primary-700 dark:bg-primary-950/40 dark:text-primary-400",
    completed:
        "bg-success-100 text-success-700 dark:bg-success-950/40 dark:text-success-400",
    cancelled: "bg-slate-200 text-slate-600 dark:bg-slate-800 dark:text-slate-400",
};

export default function Index({ transfers, filters }) {
    const { can } = useAuthorization();
    const canCreate = can("stock-transfers-create");

    const handleFilterChange = (key, value) => {
        router.get(
            route("stock-transfers.index"),
            { ...filters, [key]: value },
            { preserveState: true, replace: true }
        );
    };

    return (
        <>
            <Head title="Transfer Stok" />

            <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h1 className="text-2xl font-bold text-slate-900 dark:text-white">
                        Transfer Stok
                    </h1>
                    <p className="text-sm text-slate-500 dark:text-slate-400">
                        Perpindahan stok antar outlet, tercatat di ledger.
                    </p>
                </div>
                {canCreate && (
                    <Button
                        type="link"
                        href={route("stock-transfers.create")}
                        icon={<IconCirclePlus size={18} strokeWidth={1.5} />}
                        className="bg-primary-500 hover:bg-primary-600 text-white shadow-lg shadow-primary-500/30"
                        label="Buat Transfer"
                    />
                )}
            </div>

            <div className="mb-4 grid grid-cols-1 gap-3 rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900 md:grid-cols-3">
                <div className="relative md:col-span-2">
                    <input
                        type="text"
                        value={filters.search || ""}
                        onChange={(event) =>
                            handleFilterChange("search", event.target.value)
                        }
                        placeholder="Cari kode transfer..."
                        className="h-11 w-full rounded-xl border border-slate-200 bg-slate-50 px-4 pr-11 text-sm text-slate-800 outline-none transition focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                    />
                    <div className="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-4 text-slate-400">
                        <IconSearch size={18} />
                    </div>
                </div>

                <select
                    value={filters.status || ""}
                    onChange={(event) =>
                        handleFilterChange("status", event.target.value)
                    }
                    className="h-11 rounded-xl border border-slate-200 bg-slate-50 px-4 text-sm text-slate-800 outline-none transition focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                >
                    <option value="">Semua Status</option>
                    <option value="draft">Draft</option>
                    <option value="in_transit">Dalam Perjalanan</option>
                    <option value="completed">Selesai</option>
                    <option value="cancelled">Dibatalkan</option>
                </select>
            </div>

            <Table.Card title="Daftar Transfer Stok">
                <Table>
                    <Table.Thead>
                        <tr>
                            <Table.Th>Kode</Table.Th>
                            <Table.Th>Dari</Table.Th>
                            <Table.Th>Ke</Table.Th>
                            <Table.Th>Status</Table.Th>
                            <Table.Th>Jumlah Item</Table.Th>
                            <Table.Th className="w-24 text-center">Aksi</Table.Th>
                        </tr>
                    </Table.Thead>
                    <Table.Tbody>
                        {transfers.data.length > 0 ? (
                            transfers.data.map((transfer) => (
                                <tr
                                    key={transfer.id}
                                    className="transition-colors hover:bg-slate-50 dark:hover:bg-slate-800/50"
                                >
                                    <Table.Td>
                                        <p className="font-semibold text-slate-800 dark:text-slate-200">
                                            {transfer.code}
                                        </p>
                                    </Table.Td>
                                    <Table.Td>{transfer.from_outlet?.name || "-"}</Table.Td>
                                    <Table.Td>{transfer.to_outlet?.name || "-"}</Table.Td>
                                    <Table.Td>
                                        <span
                                            className={`inline-flex rounded-full px-2.5 py-1 text-xs font-semibold ${
                                                STATUS_TONES[transfer.status] ||
                                                STATUS_TONES.draft
                                            }`}
                                        >
                                            {STATUS_LABELS[transfer.status] || transfer.status}
                                        </span>
                                    </Table.Td>
                                    <Table.Td>{transfer.items_count}</Table.Td>
                                    <Table.Td className="text-center">
                                        <Link
                                            href={route("stock-transfers.show", transfer.id)}
                                            className="inline-flex rounded-xl border border-slate-200 bg-slate-50 p-2 text-slate-600 transition hover:border-primary-300 hover:text-primary-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300 dark:hover:border-primary-700 dark:hover:text-primary-400"
                                        >
                                            <IconEye size={18} />
                                        </Link>
                                    </Table.Td>
                                </tr>
                            ))
                        ) : (
                            <Table.Empty
                                colSpan={6}
                                message={
                                    <div className="text-slate-500 dark:text-slate-400">
                                        Belum ada transfer stok.
                                    </div>
                                }
                            >
                                <div className="mx-auto mb-3 flex h-16 w-16 items-center justify-center rounded-full bg-slate-100 dark:bg-slate-800">
                                    <IconArrowsExchange size={28} className="text-slate-400" />
                                </div>
                            </Table.Empty>
                        )}
                    </Table.Tbody>
                </Table>
            </Table.Card>

            {transfers.last_page > 1 && <Pagination links={transfers.links} />}
        </>
    );
}

Index.layout = (page) => <DashboardLayout children={page} />;
