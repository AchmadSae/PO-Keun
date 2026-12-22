import React from "react";
import DashboardLayout from "@/Layouts/DashboardLayout";
import { Head, Link, router } from "@inertiajs/react";
import Button from "@/Components/Dashboard/Button";
import Table from "@/Components/Dashboard/Table";
import {
    IconArrowLeft,
    IconArrowsExchange,
    IconBan,
    IconPackageExport,
    IconPackageImport,
} from "@tabler/icons-react";
import toast from "react-hot-toast";
import { useAuthorization } from "@/Utils/authorization";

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

const formatDateTime = (value) =>
    value
        ? new Intl.DateTimeFormat("id-ID", {
              dateStyle: "medium",
              timeStyle: "short",
          }).format(new Date(value))
        : "-";

export default function Show({ stockTransfer }) {
    const { can } = useAuthorization();
    const isDraft = stockTransfer.status === "draft";
    const isInTransit = stockTransfer.status === "in_transit";

    const send = () => {
        router.post(
            route("stock-transfers.send", stockTransfer.id),
            {},
            {
                preserveScroll: true,
                onSuccess: () => toast.success("Transfer stok dikirim"),
                onError: () =>
                    toast.error(
                        "Gagal mengirim transfer. Pastikan Anda berada di outlet asal dan stok mencukupi."
                    ),
            }
        );
    };

    const receive = () => {
        router.post(
            route("stock-transfers.receive", stockTransfer.id),
            {},
            {
                preserveScroll: true,
                onSuccess: () => toast.success("Transfer stok diterima"),
                onError: () =>
                    toast.error(
                        "Gagal menerima transfer. Pastikan Anda berada di outlet tujuan."
                    ),
            }
        );
    };

    const cancel = () => {
        router.post(
            route("stock-transfers.cancel", stockTransfer.id),
            {},
            {
                preserveScroll: true,
                onSuccess: () => toast.success("Transfer stok dibatalkan"),
                onError: () => toast.error("Gagal membatalkan transfer."),
            }
        );
    };

    return (
        <>
            <Head title={stockTransfer.code} />

            <div className="mb-6">
                <Link
                    href={route("stock-transfers.index")}
                    className="mb-3 inline-flex items-center gap-2 text-sm text-slate-500 hover:text-primary-600"
                >
                    <IconArrowLeft size={16} />
                    Kembali ke daftar transfer stok
                </Link>

                <div className="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                    <div>
                        <div className="mb-2 flex items-center gap-2">
                            <h1 className="text-2xl font-bold text-slate-900 dark:text-white">
                                {stockTransfer.code}
                            </h1>
                            <span
                                className={`inline-flex rounded-full px-2.5 py-1 text-xs font-semibold ${
                                    STATUS_TONES[stockTransfer.status] ||
                                    STATUS_TONES.draft
                                }`}
                            >
                                {STATUS_LABELS[stockTransfer.status] ||
                                    stockTransfer.status}
                            </span>
                        </div>
                        <p className="text-sm text-slate-500 dark:text-slate-400">
                            {stockTransfer.from_outlet?.name || "-"}
                            {" → "}
                            {stockTransfer.to_outlet?.name || "-"}
                        </p>
                        <p className="text-sm text-slate-500 dark:text-slate-400">
                            Dibuat oleh {stockTransfer.creator?.name || "-"} •{" "}
                            {formatDateTime(stockTransfer.created_at)}
                        </p>
                    </div>

                    <div className="flex flex-wrap gap-2">
                        {isDraft && can("stock-transfers-send") && (
                            <Button
                                type="button"
                                icon={<IconPackageExport size={18} />}
                                className="bg-primary-500 hover:bg-primary-600 text-white shadow-lg shadow-primary-500/20"
                                label="Kirim"
                                onClick={send}
                            />
                        )}
                        {isInTransit && can("stock-transfers-receive") && (
                            <Button
                                type="button"
                                icon={<IconPackageImport size={18} />}
                                className="bg-success-500 hover:bg-success-600 text-white shadow-lg shadow-success-500/20"
                                label="Terima"
                                onClick={receive}
                            />
                        )}
                        {isDraft && can("stock-transfers-cancel") && (
                            <Button
                                type="button"
                                icon={<IconBan size={18} />}
                                className="border border-danger-200 bg-white text-danger-600 hover:bg-danger-50 dark:border-danger-900 dark:bg-slate-900 dark:text-danger-400"
                                label="Batalkan"
                                onClick={cancel}
                            />
                        )}
                    </div>
                </div>
            </div>

            <div className="grid gap-6 xl:grid-cols-[1.7fr_1fr]">
                <div className="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                    <h2 className="mb-4 text-lg font-semibold text-slate-900 dark:text-white">
                        Item Transfer
                    </h2>

                    <Table>
                        <Table.Thead>
                            <tr>
                                <Table.Th>Produk</Table.Th>
                                <Table.Th>SKU/Barcode</Table.Th>
                                <Table.Th>Qty</Table.Th>
                            </tr>
                        </Table.Thead>
                        <Table.Tbody>
                            {stockTransfer.items.length > 0 ? (
                                stockTransfer.items.map((item) => (
                                    <tr key={item.id}>
                                        <Table.Td>{item.product?.title || "-"}</Table.Td>
                                        <Table.Td>
                                            {item.product?.sku ||
                                                item.product?.barcode ||
                                                "-"}
                                        </Table.Td>
                                        <Table.Td>{item.qty}</Table.Td>
                                    </tr>
                                ))
                            ) : (
                                <Table.Empty
                                    colSpan={3}
                                    message={
                                        <div className="text-slate-500 dark:text-slate-400">
                                            Tidak ada item.
                                        </div>
                                    }
                                >
                                    <div className="mx-auto mb-3 flex h-16 w-16 items-center justify-center rounded-full bg-slate-100 dark:bg-slate-800">
                                        <IconArrowsExchange
                                            size={28}
                                            className="text-slate-400"
                                        />
                                    </div>
                                </Table.Empty>
                            )}
                        </Table.Tbody>
                    </Table>
                </div>

                <div className="space-y-6">
                    <div className="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                        <h2 className="mb-4 text-lg font-semibold text-slate-900 dark:text-white">
                            Riwayat
                        </h2>
                        <ul className="space-y-3 text-sm text-slate-500 dark:text-slate-400">
                            <li>
                                Dibuat: {stockTransfer.creator?.name || "-"} •{" "}
                                {formatDateTime(stockTransfer.created_at)}
                            </li>
                            {stockTransfer.sent_at && (
                                <li>
                                    Dikirim: {stockTransfer.sender?.name || "-"} •{" "}
                                    {formatDateTime(stockTransfer.sent_at)}
                                </li>
                            )}
                            {stockTransfer.received_at && (
                                <li>
                                    Diterima: {stockTransfer.receiver?.name || "-"} •{" "}
                                    {formatDateTime(stockTransfer.received_at)}
                                </li>
                            )}
                            {stockTransfer.cancelled_at && (
                                <li>
                                    Dibatalkan: {stockTransfer.canceller?.name || "-"} •{" "}
                                    {formatDateTime(stockTransfer.cancelled_at)}
                                </li>
                            )}
                        </ul>
                    </div>

                    {stockTransfer.notes && (
                        <div className="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                            <h2 className="mb-2 text-lg font-semibold text-slate-900 dark:text-white">
                                Catatan
                            </h2>
                            <p className="text-sm text-slate-500 dark:text-slate-400">
                                {stockTransfer.notes}
                            </p>
                        </div>
                    )}
                </div>
            </div>
        </>
    );
}

Show.layout = (page) => <DashboardLayout children={page} />;
