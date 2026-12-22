import React, { useState } from "react";
import { Head, router } from "@inertiajs/react";
import DashboardLayout from "@/Layouts/DashboardLayout";
import toast from "react-hot-toast";
import { IconTag } from "@tabler/icons-react";
import { useAuthorization } from "@/Utils/authorization";

const formatCurrency = (value = 0) =>
    new Intl.NumberFormat("id-ID", {
        style: "currency",
        currency: "IDR",
        minimumFractionDigits: 0,
    }).format(value || 0);

/**
 * A per-outlet price list for every product and variant (P5-02). The underlying override
 * (ProductOutletSetting.sell_price / its variant equivalent) already existed; this page is the
 * first UI to see and change it across outlets at once.
 */
function PriceCell({ row, outletId, canEdit }) {
    const [editing, setEditing] = useState(false);
    const [value, setValue] = useState(row.prices[outletId] ?? 0);
    const [saving, setSaving] = useState(false);

    const save = () => {
        setSaving(true);
        router.put(
            route("price-lists.update"),
            {
                kind: row.kind,
                id: row.id,
                outlet_id: outletId,
                sell_price: Number(value) || 0,
            },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    setEditing(false);
                    toast.success("Harga diperbarui");
                },
                onError: () => toast.error("Gagal memperbarui harga"),
                onFinish: () => setSaving(false),
            }
        );
    };

    if (!canEdit) {
        return (
            <span className="text-sm text-slate-700 dark:text-slate-300">
                {formatCurrency(row.prices[outletId])}
            </span>
        );
    }

    if (!editing) {
        return (
            <button
                type="button"
                onClick={() => setEditing(true)}
                className="text-sm text-slate-700 dark:text-slate-300 hover:underline"
            >
                {formatCurrency(row.prices[outletId])}
            </button>
        );
    }

    return (
        <div className="flex items-center gap-1">
            <input
                type="number"
                autoFocus
                value={value}
                onChange={(e) => setValue(e.target.value)}
                onKeyDown={(e) => e.key === "Enter" && save()}
                className="h-8 w-28 px-2 text-sm rounded-lg border border-primary-300 bg-white dark:bg-slate-800 dark:border-primary-700"
            />
            <button
                type="button"
                disabled={saving}
                onClick={save}
                className="text-xs px-2 py-1 rounded-lg bg-primary-500 text-white disabled:opacity-50"
            >
                OK
            </button>
            <button
                type="button"
                onClick={() => setEditing(false)}
                className="text-xs text-slate-400 hover:text-slate-600"
            >
                Batal
            </button>
        </div>
    );
}

export default function Index({ outlets, rows }) {
    const { can } = useAuthorization();
    const canEdit = can("price-lists-edit");

    return (
        <>
            <Head title="Daftar Harga" />

            <div className="w-full">
                <div className="mb-6">
                    <h1 className="text-2xl font-bold text-slate-900 dark:text-white flex items-center gap-2">
                        <IconTag size={24} />
                        Daftar Harga
                    </h1>
                    <p className="text-sm text-slate-500 dark:text-slate-400">
                        Harga jual produk (dan varian) di setiap outlet.
                        {canEdit
                            ? " Klik harga untuk mengubahnya."
                            : " Anda tidak punya izin mengubah harga."}
                    </p>
                </div>

                <div className="overflow-x-auto rounded-2xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="text-left text-xs uppercase text-slate-400 border-b border-slate-200 dark:border-slate-800">
                                <th className="py-3 px-4">Produk</th>
                                <th className="py-3 px-4">SKU</th>
                                <th className="py-3 px-4">Kategori</th>
                                {outlets.map((outlet) => (
                                    <th key={outlet.id} className="py-3 px-4">
                                        {outlet.name}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {rows.length === 0 ? (
                                <tr>
                                    <td
                                        colSpan={3 + outlets.length}
                                        className="py-8 text-center text-slate-400"
                                    >
                                        Belum ada produk
                                    </td>
                                </tr>
                            ) : (
                                rows.map((row) => (
                                    <tr
                                        key={`${row.kind}-${row.id}`}
                                        className="border-b border-slate-100 dark:border-slate-800 last:border-0"
                                    >
                                        <td className="py-3 px-4 text-slate-800 dark:text-slate-200">
                                            {row.title}
                                        </td>
                                        <td className="py-3 px-4 text-slate-500">
                                            {row.sku || "-"}
                                        </td>
                                        <td className="py-3 px-4 text-slate-500">
                                            {row.category || "-"}
                                        </td>
                                        {outlets.map((outlet) => (
                                            <td
                                                key={outlet.id}
                                                className="py-3 px-4"
                                            >
                                                <PriceCell
                                                    row={row}
                                                    outletId={outlet.id}
                                                    canEdit={canEdit}
                                                />
                                            </td>
                                        ))}
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>
            </div>
        </>
    );
}

Index.layout = (page) => <DashboardLayout children={page} />;
