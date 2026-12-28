import React, { useEffect, useState } from "react";
import axios from "axios";
import toast from "react-hot-toast";
import useCapabilities from "@/Utils/Capability";
import Input from "@/Components/Dashboard/Input";
import {
    IconPlus,
    IconTrash,
    IconLayersSubtract,
    IconX,
} from "@tabler/icons-react";

const emptyForm = {
    sku: "",
    barcode: "",
    buy_price: "",
    sell_price: "",
    stock: "",
    is_active: true,
    rows: [{ product_attribute_id: "", value: "" }],
};

/**
 * Attribute + variant management for one product (P5-01). Visible only with the
 * retail.variant.manage capability; Fnb tenants never see this section.
 */
export default function VariantManager({ product }) {
    const { hasCapability } = useCapabilities();
    const canManage = hasCapability("retail.variant.manage");

    const [attributes, setAttributes] = useState([]);
    const [variants, setVariants] = useState([]);
    const [loading, setLoading] = useState(true);
    const [newAttributeName, setNewAttributeName] = useState("");
    const [form, setForm] = useState(emptyForm);
    const [editingId, setEditingId] = useState(null);
    const [saving, setSaving] = useState(false);

    const load = () => {
        setLoading(true);
        Promise.all([
            axios.get(route("product-attributes.index")),
            axios.get(route("products.variants.index", product.id)),
        ])
            .then(([attributeRes, variantRes]) => {
                setAttributes(attributeRes.data.data);
                setVariants(variantRes.data.data);
            })
            .catch(() => toast.error("Gagal memuat data varian"))
            .finally(() => setLoading(false));
    };

    useEffect(() => {
        if (canManage) load();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    if (!canManage) return null;

    const addAttributeRow = () =>
        setForm((f) => ({
            ...f,
            rows: [...f.rows, { product_attribute_id: "", value: "" }],
        }));

    const removeAttributeRow = (index) =>
        setForm((f) => ({
            ...f,
            rows: f.rows.filter((_, i) => i !== index),
        }));

    const updateRow = (index, key, value) =>
        setForm((f) => ({
            ...f,
            rows: f.rows.map((row, i) =>
                i === index ? { ...row, [key]: value } : row
            ),
        }));

    const createAttribute = () => {
        if (!newAttributeName.trim()) return;

        axios
            .post(route("product-attributes.store"), {
                name: newAttributeName.trim(),
            })
            .then((response) => {
                setAttributes((prev) => [...prev, response.data.data]);
                setNewAttributeName("");
                toast.success("Atribut ditambahkan");
            })
            .catch((error) => {
                toast.error(
                    error.response?.data?.message || "Gagal menambah atribut"
                );
            });
    };

    const startEdit = (variant) => {
        setEditingId(variant.id);
        setForm({
            sku: variant.sku || "",
            barcode: variant.barcode || "",
            buy_price: variant.buy_price,
            sell_price: variant.sell_price,
            stock: variant.stock,
            is_active: variant.is_active,
            rows: variant.values.map((v) => ({
                product_attribute_id: v.product_attribute_id,
                value: v.value,
            })),
        });
    };

    const cancelEdit = () => {
        setEditingId(null);
        setForm(emptyForm);
    };

    const submitVariant = () => {
        const payload = {
            sku: form.sku || null,
            barcode: form.barcode || null,
            buy_price: Number(form.buy_price) || 0,
            sell_price: Number(form.sell_price) || 0,
            stock: Number(form.stock) || 0,
            is_active: !!form.is_active,
            attributes: form.rows.filter(
                (row) => row.product_attribute_id && row.value
            ),
        };

        if (payload.attributes.length === 0) {
            toast.error("Pilih minimal satu atribut dan nilainya");
            return;
        }

        setSaving(true);

        const request = editingId
            ? axios.put(
                  route("products.variants.update", [product.id, editingId]),
                  payload
              )
            : axios.post(
                  route("products.variants.store", product.id),
                  payload
              );

        request
            .then(() => {
                toast.success(
                    editingId ? "Varian diperbarui" : "Varian ditambahkan"
                );
                cancelEdit();
                load();
            })
            .catch((error) => {
                const message =
                    error.response?.data?.errors
                        ? Object.values(error.response.data.errors)[0][0]
                        : error.response?.data?.message ||
                          "Gagal menyimpan varian";
                toast.error(message);
            })
            .finally(() => setSaving(false));
    };

    const deleteVariant = (variant) => {
        const label =
            variant.values?.map((v) => v.value).join(" / ") ||
            variant.sku ||
            `#${variant.id}`;
        if (!confirm(`Hapus varian "${label}"?`)) return;

        axios
            .delete(
                route("products.variants.destroy", [product.id, variant.id])
            )
            .then(() => {
                toast.success("Varian dihapus");
                load();
            })
            .catch((error) =>
                toast.error(
                    error.response?.data?.message ?? "Gagal menghapus varian"
                )
            );
    };

    return (
        <div className="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-5">
            <h3 className="text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1 flex items-center gap-2">
                <IconLayersSubtract size={18} />
                Varian Produk
            </h3>
            <p className="text-xs text-slate-500 dark:text-slate-400 mb-4">
                Begitu produk punya minimal satu varian, harga dan stok dasar
                produk di atas tidak lagi dipakai untuk penjualan — kasir
                selalu menjual varian (lewat pencarian barcode/SKU).
            </p>

            {loading ? (
                <p className="text-sm text-slate-400">Memuat...</p>
            ) : (
                <>
                    {variants.length > 0 && (
                        <div className="overflow-x-auto mb-4">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="text-left text-xs uppercase text-slate-400">
                                        <th className="py-2 pr-3">Varian</th>
                                        <th className="py-2 pr-3">SKU</th>
                                        <th className="py-2 pr-3">Barcode</th>
                                        <th className="py-2 pr-3">
                                            Harga Jual
                                        </th>
                                        <th className="py-2 pr-3">Stok</th>
                                        <th className="py-2 pr-3" />
                                    </tr>
                                </thead>
                                <tbody>
                                    {variants.map((variant) => (
                                        <tr
                                            key={variant.id}
                                            className="border-t border-slate-100 dark:border-slate-800"
                                        >
                                            <td className="py-2 pr-3">
                                                {variant.values
                                                    .map((v) => v.value)
                                                    .join(" / ")}
                                                {!variant.is_active && (
                                                    <span className="ml-2 text-xs text-slate-400">
                                                        (nonaktif)
                                                    </span>
                                                )}
                                            </td>
                                            <td className="py-2 pr-3">
                                                {variant.sku || "-"}
                                            </td>
                                            <td className="py-2 pr-3">
                                                {variant.barcode || "-"}
                                            </td>
                                            <td className="py-2 pr-3">
                                                Rp{" "}
                                                {Number(
                                                    variant.sell_price
                                                ).toLocaleString("id-ID")}
                                            </td>
                                            <td className="py-2 pr-3">
                                                {variant.stock}
                                            </td>
                                            <td className="py-2 pr-3 text-right whitespace-nowrap">
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        startEdit(variant)
                                                    }
                                                    className="text-primary-600 hover:underline mr-3"
                                                >
                                                    Edit
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        deleteVariant(variant)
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
                                {editingId ? "Edit Varian" : "Tambah Varian"}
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

                        <div className="space-y-2 mb-3">
                            {form.rows.map((row, index) => (
                                <div
                                    key={index}
                                    className="flex items-center gap-2"
                                >
                                    <select
                                        value={row.product_attribute_id}
                                        onChange={(e) =>
                                            updateRow(
                                                index,
                                                "product_attribute_id",
                                                e.target.value
                                            )
                                        }
                                        className="h-10 px-3 text-sm rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 flex-1"
                                    >
                                        <option value="">Atribut</option>
                                        {attributes.map((attribute) => (
                                            <option
                                                key={attribute.id}
                                                value={attribute.id}
                                            >
                                                {attribute.name}
                                            </option>
                                        ))}
                                    </select>
                                    <input
                                        type="text"
                                        placeholder="Nilai (mis. Merah)"
                                        value={row.value}
                                        onChange={(e) =>
                                            updateRow(
                                                index,
                                                "value",
                                                e.target.value
                                            )
                                        }
                                        className="h-10 px-3 text-sm rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 flex-1"
                                    />
                                    {form.rows.length > 1 && (
                                        <button
                                            type="button"
                                            onClick={() =>
                                                removeAttributeRow(index)
                                            }
                                            className="text-slate-400 hover:text-danger-500"
                                        >
                                            <IconX size={16} />
                                        </button>
                                    )}
                                </div>
                            ))}
                            <button
                                type="button"
                                onClick={addAttributeRow}
                                className="text-xs text-primary-600 hover:underline flex items-center gap-1"
                            >
                                <IconPlus size={14} /> Tambah atribut
                            </button>
                        </div>

                        <div className="flex items-center gap-2 mb-3">
                            <input
                                type="text"
                                placeholder="Nama atribut baru (mis. Ukuran)"
                                value={newAttributeName}
                                onChange={(e) =>
                                    setNewAttributeName(e.target.value)
                                }
                                className="h-9 px-3 text-xs rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 flex-1"
                            />
                            <button
                                type="button"
                                onClick={createAttribute}
                                className="h-9 px-3 text-xs rounded-lg bg-slate-200 dark:bg-slate-700 hover:bg-slate-300 dark:hover:bg-slate-600"
                            >
                                + Atribut Baru
                            </button>
                        </div>

                        <div className="grid grid-cols-2 md:grid-cols-5 gap-3">
                            <Input
                                type="text"
                                label="SKU"
                                value={form.sku}
                                onChange={(e) =>
                                    setForm((f) => ({
                                        ...f,
                                        sku: e.target.value,
                                    }))
                                }
                            />
                            <Input
                                type="text"
                                label="Barcode"
                                value={form.barcode}
                                onChange={(e) =>
                                    setForm((f) => ({
                                        ...f,
                                        barcode: e.target.value,
                                    }))
                                }
                            />
                            <Input
                                type="number"
                                label="Harga Beli"
                                value={form.buy_price}
                                onChange={(e) =>
                                    setForm((f) => ({
                                        ...f,
                                        buy_price: e.target.value,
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
                                type="number"
                                label="Stok"
                                value={form.stock}
                                onChange={(e) =>
                                    setForm((f) => ({
                                        ...f,
                                        stock: e.target.value,
                                    }))
                                }
                            />
                        </div>

                        <div className="flex items-center justify-between mt-3">
                            <label className="flex items-center gap-2 text-xs text-slate-500">
                                <input
                                    type="checkbox"
                                    checked={form.is_active}
                                    onChange={(e) =>
                                        setForm((f) => ({
                                            ...f,
                                            is_active: e.target.checked,
                                        }))
                                    }
                                />
                                Aktif dijual
                            </label>
                            <button
                                type="button"
                                disabled={saving}
                                onClick={submitVariant}
                                className="px-4 py-2 rounded-xl bg-primary-500 hover:bg-primary-600 text-white text-sm font-medium disabled:opacity-50"
                            >
                                {saving
                                    ? "Menyimpan..."
                                    : editingId
                                    ? "Simpan Perubahan"
                                    : "Tambah Varian"}
                            </button>
                        </div>
                    </div>
                </>
            )}
        </div>
    );
}
