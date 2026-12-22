import React, { useEffect, useState } from "react";
import axios from "axios";
import toast from "react-hot-toast";
import useCapabilities from "@/Utils/Capability";
import Input from "@/Components/Dashboard/Input";
import { IconPlus, IconTrash, IconRuler2, IconX } from "@tabler/icons-react";

const emptyForm = {
    name: "",
    conversion_factor: "",
    sell_price: "",
    barcode: "",
};

/**
 * Optional alternate selling units for one product (P5-02), e.g. "Dus" = 12 "Pcs". Visible only
 * with the retail.uom.manage capability. A product that already has variants (P5-01) cannot be
 * given units (ProductUnitService rejects it); the server's error message explains why.
 */
export default function UnitManager({ product }) {
    const { hasCapability } = useCapabilities();
    const canManage = hasCapability("retail.uom.manage");

    const [units, setUnits] = useState([]);
    const [loading, setLoading] = useState(true);
    const [form, setForm] = useState(emptyForm);
    const [editingId, setEditingId] = useState(null);
    const [saving, setSaving] = useState(false);

    const load = () => {
        setLoading(true);
        axios
            .get(route("products.units.index", product.id))
            .then((res) => setUnits(res.data.data))
            .catch(() => toast.error("Gagal memuat satuan jual"))
            .finally(() => setLoading(false));
    };

    useEffect(() => {
        if (canManage) load();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    if (!canManage) return null;

    const startEdit = (unit) => {
        setEditingId(unit.id);
        setForm({
            name: unit.name,
            conversion_factor: unit.conversion_factor,
            sell_price: unit.sell_price,
            barcode: unit.barcode || "",
        });
    };

    const cancelEdit = () => {
        setEditingId(null);
        setForm(emptyForm);
    };

    const submitUnit = () => {
        if (!form.name.trim() || !form.conversion_factor) {
            toast.error("Isi nama dan faktor konversi");
            return;
        }

        const payload = {
            name: form.name.trim(),
            conversion_factor: Number(form.conversion_factor) || 1,
            sell_price: Number(form.sell_price) || 0,
            barcode: form.barcode || null,
        };

        setSaving(true);

        const request = editingId
            ? axios.put(
                  route("products.units.update", [product.id, editingId]),
                  payload
              )
            : axios.post(route("products.units.store", product.id), payload);

        request
            .then(() => {
                toast.success(
                    editingId ? "Satuan diperbarui" : "Satuan ditambahkan"
                );
                cancelEdit();
                load();
            })
            .catch((error) => {
                const message =
                    error.response?.data?.errors
                        ? Object.values(error.response.data.errors)[0][0]
                        : error.response?.data?.message ||
                          "Gagal menyimpan satuan";
                toast.error(message);
            })
            .finally(() => setSaving(false));
    };

    const deleteUnit = (unit) => {
        if (!confirm(`Hapus satuan "${unit.name}"?`)) return;

        axios
            .delete(route("products.units.destroy", [product.id, unit.id]))
            .then(() => {
                toast.success("Satuan dihapus");
                load();
            })
            .catch(() => toast.error("Gagal menghapus satuan"));
    };

    return (
        <div className="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-5">
            <h3 className="text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1 flex items-center gap-2">
                <IconRuler2 size={18} />
                Satuan Jual Lain
            </h3>
            <p className="text-xs text-slate-500 dark:text-slate-400 mb-4">
                Opsional: cara lain menjual stok dasar produk ini (mis. "Dus"
                berisi 12 "Pcs"), dengan harga sendiri. Kasir memilih satuan
                saat menambah ke keranjang. Tidak berlaku untuk produk yang
                sudah punya varian.
            </p>

            {loading ? (
                <p className="text-sm text-slate-400">Memuat...</p>
            ) : (
                <>
                    {units.length > 0 && (
                        <div className="overflow-x-auto mb-4">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="text-left text-xs uppercase text-slate-400">
                                        <th className="py-2 pr-3">Satuan</th>
                                        <th className="py-2 pr-3">
                                            Konversi
                                        </th>
                                        <th className="py-2 pr-3">
                                            Harga Jual
                                        </th>
                                        <th className="py-2 pr-3">Barcode</th>
                                        <th className="py-2 pr-3" />
                                    </tr>
                                </thead>
                                <tbody>
                                    {units.map((unit) => (
                                        <tr
                                            key={unit.id}
                                            className="border-t border-slate-100 dark:border-slate-800"
                                        >
                                            <td className="py-2 pr-3">
                                                {unit.name}
                                            </td>
                                            <td className="py-2 pr-3">
                                                1 = {unit.conversion_factor}{" "}
                                                satuan dasar
                                            </td>
                                            <td className="py-2 pr-3">
                                                Rp{" "}
                                                {Number(
                                                    unit.sell_price
                                                ).toLocaleString("id-ID")}
                                            </td>
                                            <td className="py-2 pr-3">
                                                {unit.barcode || "-"}
                                            </td>
                                            <td className="py-2 pr-3 text-right whitespace-nowrap">
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        startEdit(unit)
                                                    }
                                                    className="text-primary-600 hover:underline mr-3"
                                                >
                                                    Edit
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        deleteUnit(unit)
                                                    }
                                                    className="text-danger-500 hover:underline"
                                                >
                                                    <IconTrash size={14} />
                                                </button>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}

                    <div className="rounded-xl border border-dashed border-slate-300 dark:border-slate-700 p-4">
                        <div className="flex items-center justify-between mb-3">
                            <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">
                                {editingId ? "Edit Satuan" : "Tambah Satuan"}
                            </p>
                            {editingId && (
                                <button
                                    type="button"
                                    onClick={cancelEdit}
                                    className="text-xs text-slate-400 hover:text-slate-600 flex items-center gap-1"
                                >
                                    <IconX size={14} /> Batal
                                </button>
                            )}
                        </div>

                        <div className="grid grid-cols-2 md:grid-cols-4 gap-3">
                            <Input
                                type="text"
                                label="Nama (mis. Dus)"
                                value={form.name}
                                onChange={(e) =>
                                    setForm((f) => ({
                                        ...f,
                                        name: e.target.value,
                                    }))
                                }
                            />
                            <Input
                                type="number"
                                label="1 Satuan = ? Satuan Dasar"
                                value={form.conversion_factor}
                                onChange={(e) =>
                                    setForm((f) => ({
                                        ...f,
                                        conversion_factor: e.target.value,
                                    }))
                                }
                            />
                            <Input
                                type="number"
                                label="Harga Jual"
                                value={form.sell_price}
                                onChange={(e) =>
                                    setForm((f) => ({
                                        ...f,
                                        sell_price: e.target.value,
                                    }))
                                }
                            />
                            <Input
                                type="text"
                                label="Barcode (opsional)"
                                value={form.barcode}
                                onChange={(e) =>
                                    setForm((f) => ({
                                        ...f,
                                        barcode: e.target.value,
                                    }))
                                }
                            />
                        </div>

                        <div className="flex items-center justify-end mt-3">
                            <button
                                type="button"
                                disabled={saving}
                                onClick={submitUnit}
                                className="px-4 py-2 rounded-xl bg-primary-500 hover:bg-primary-600 text-white text-sm font-medium disabled:opacity-50 flex items-center gap-1"
                            >
                                <IconPlus size={14} />
                                {saving
                                    ? "Menyimpan..."
                                    : editingId
                                    ? "Simpan Perubahan"
                                    : "Tambah Satuan"}
                            </button>
                        </div>
                    </div>
                </>
            )}
        </div>
    );
}
