import React from "react";
import DashboardLayout from "@/Layouts/DashboardLayout";
import { Head, Link, router } from "@inertiajs/react";
import Table from "@/Components/Dashboard/Table";
import Pagination from "@/Components/Dashboard/Pagination";
import { IconCalendarTime } from "@tabler/icons-react";

const formatDate = (value) =>
    value
        ? new Intl.DateTimeFormat("id-ID", { dateStyle: "medium" }).format(new Date(value))
        : "-";

const isExpired = (value) => value && new Date(value) < new Date(new Date().toDateString());

const isExpiringSoon = (value, days) => {
    if (!value) return false;
    const expiry = new Date(value);
    const today = new Date(new Date().toDateString());
    const threshold = new Date(today);
    threshold.setDate(threshold.getDate() + days);
    return expiry >= today && expiry <= threshold;
};

export default function Index({ batches, products, filters, nearExpiryDays }) {
    const updateFilter = (key, value) => {
        router.get(
            route("product-batches.index"),
            {
                ...filters,
                [key]: value,
            },
            {
                preserveState: true,
                replace: true,
            }
        );
    };

    return (
        <>
            <Head title="Batch & Kedaluwarsa" />

            <div className="mb-6">
                <h1 className="text-2xl font-bold text-slate-900 dark:text-white">
                    Batch & Kedaluwarsa
                </h1>
                <p className="text-sm text-slate-500 dark:text-slate-400">
                    Pelacakan nomor batch/lot dan tanggal kedaluwarsa dari penerimaan barang.
                </p>
            </div>

            <div className="mb-4 grid grid-cols-1 gap-3 rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900 md:grid-cols-3">
                <select
                    value={filters.product_id || ""}
                    onChange={(event) =>
                        updateFilter("product_id", event.target.value)
                    }
                    className="h-11 rounded-xl border border-slate-200 bg-slate-50 px-4 text-sm text-slate-800 outline-none transition focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                >
                    <option value="">Semua Produk</option>
                    {products.map((product) => (
                        <option key={product.id} value={product.id}>
                            {product.title}
                        </option>
                    ))}
                </select>

                <select
                    value={filters.status || ""}
                    onChange={(event) =>
                        updateFilter("status", event.target.value)
                    }
                    className="h-11 rounded-xl border border-slate-200 bg-slate-50 px-4 text-sm text-slate-800 outline-none transition focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                >
                    <option value="">Semua Status</option>
                    <option value="expired">Sudah Kedaluwarsa</option>
                    <option value="expiring_soon">Segera Kedaluwarsa ({nearExpiryDays} hari)</option>
                </select>
            </div>

            <Table.Card title="Daftar Batch">
                <Table>
                    <Table.Thead>
                        <tr>
                            <Table.Th>Produk</Table.Th>
                            <Table.Th>Batch/Lot</Table.Th>
                            <Table.Th>Kedaluwarsa</Table.Th>
                            <Table.Th>Qty Diterima</Table.Th>
                            <Table.Th>Outlet</Table.Th>
                            <Table.Th>Dokumen Penerimaan</Table.Th>
                        </tr>
                    </Table.Thead>
                    <Table.Tbody>
                        {batches.data.length > 0 ? (
                            batches.data.map((item) => {
                                const expired = isExpired(item.expiry_date);
                                const expiringSoon = !expired && isExpiringSoon(item.expiry_date, nearExpiryDays);

                                return (
                                    <tr
                                        key={item.id}
                                        className="transition-colors hover:bg-slate-50 dark:hover:bg-slate-800/50"
                                    >
                                        <Table.Td>
                                            <div>
                                                <p className="font-medium text-slate-800 dark:text-slate-200">
                                                    {item.product?.title || "-"}
                                                </p>
                                                <p className="text-xs text-slate-500 dark:text-slate-400">
                                                    {item.product?.barcode || item.product?.sku || "-"}
                                                </p>
                                            </div>
                                        </Table.Td>
                                        <Table.Td className="font-medium">{item.batch_number || "-"}</Table.Td>
                                        <Table.Td>
                                            <span
                                                className={
                                                    expired
                                                        ? "inline-flex rounded-full bg-danger-100 px-2.5 py-1 text-xs font-semibold text-danger-700 dark:bg-danger-950/50 dark:text-danger-400"
                                                        : expiringSoon
                                                          ? "inline-flex rounded-full bg-warning-100 px-2.5 py-1 text-xs font-semibold text-warning-700 dark:bg-warning-950/50 dark:text-warning-400"
                                                          : "text-sm text-slate-700 dark:text-slate-300"
                                                }
                                            >
                                                {formatDate(item.expiry_date)}
                                            </span>
                                        </Table.Td>
                                        <Table.Td>{item.qty_received}</Table.Td>
                                        <Table.Td>{item.goods_receiving?.outlet?.name || "-"}</Table.Td>
                                        <Table.Td>
                                            {item.goods_receiving ? (
                                                <Link
                                                    href={route("goods-receivings.show", item.goods_receiving.id)}
                                                    className="font-medium text-primary-600 hover:text-primary-700 dark:text-primary-400"
                                                >
                                                    {item.goods_receiving.document_number}
                                                </Link>
                                            ) : (
                                                "-"
                                            )}
                                        </Table.Td>
                                    </tr>
                                );
                            })
                        ) : (
                            <Table.Empty
                                colSpan={6}
                                message={
                                    <div className="text-slate-500 dark:text-slate-400">
                                        Belum ada data batch yang tercatat.
                                    </div>
                                }
                            >
                                <div className="mx-auto mb-3 flex h-16 w-16 items-center justify-center rounded-full bg-slate-100 dark:bg-slate-800">
                                    <IconCalendarTime size={28} className="text-slate-400" />
                                </div>
                            </Table.Empty>
                        )}
                    </Table.Tbody>
                </Table>
            </Table.Card>

            {batches.last_page > 1 && <Pagination links={batches.links} />}
        </>
    );
}

Index.layout = (page) => <DashboardLayout children={page} />;
