import React, { useEffect, useMemo, useState } from "react";
import DashboardLayout from "@/Layouts/DashboardLayout";
import { Head, Link, router, useForm, usePage } from "@inertiajs/react";
import Button from "@/Components/Dashboard/Button";
import Textarea from "@/Components/Dashboard/TextArea";
import Table from "@/Components/Dashboard/Table";
import {
    IconArrowLeft,
    IconArrowsExchange,
    IconPlus,
    IconSearch,
    IconTrash,
} from "@tabler/icons-react";
import toast from "react-hot-toast";

export default function Create({
    outlets,
    fromOutletName,
    availableProducts,
    productFilters,
}) {
    const { errors } = usePage().props;
    const [items, setItems] = useState([]);
    const [search, setSearch] = useState(productFilters.search || "");

    const { data, setData, post, processing } = useForm({
        to_outlet_id: "",
        notes: "",
    });

    useEffect(() => {
        setSearch(productFilters.search || "");
    }, [productFilters.search]);

    useEffect(() => {
        const timeoutId = setTimeout(() => {
            if (search === (productFilters.search || "")) {
                return;
            }

            router.get(
                route("stock-transfers.create"),
                { product_search: search },
                { preserveState: true, preserveScroll: true, replace: true }
            );
        }, 800);

        return () => clearTimeout(timeoutId);
    }, [search, productFilters.search]);

    const addItem = (product) => {
        if (items.some((item) => item.product_id === product.id)) {
            toast.error("Produk sudah ada di daftar transfer");
            return;
        }

        setItems((current) => [
            ...current,
            {
                product_id: product.id,
                title: product.title,
                stock: product.stock,
                qty: 1,
            },
        ]);
    };

    const updateQty = (productId, qty) => {
        setItems((current) =>
            current.map((item) =>
                item.product_id === productId
                    ? { ...item, qty: Math.max(1, Number(qty) || 1) }
                    : item
            )
        );
    };

    const removeItem = (productId) => {
        setItems((current) =>
            current.filter((item) => item.product_id !== productId)
        );
    };

    const submit = (event) => {
        event.preventDefault();

        if (!data.to_outlet_id) {
            toast.error("Pilih outlet tujuan");
            return;
        }

        if (items.length === 0) {
            toast.error("Tambahkan minimal satu produk");
            return;
        }

        router.post(
            route("stock-transfers.store"),
            {
                to_outlet_id: data.to_outlet_id,
                notes: data.notes,
                items: items.map((item) => ({
                    product_id: item.product_id,
                    qty: item.qty,
                })),
            },
            {
                onError: () => toast.error("Gagal membuat transfer stok"),
            }
        );
    };

    const hasSearch = useMemo(() => search.trim() !== "", [search]);

    return (
        <>
            <Head title="Buat Transfer Stok" />

            <div className="mb-6">
                <Link
                    href={route("stock-transfers.index")}
                    className="mb-3 inline-flex items-center gap-2 text-sm text-slate-500 hover:text-primary-600"
                >
                    <IconArrowLeft size={16} />
                    Kembali ke daftar transfer stok
                </Link>
                <h1 className="flex items-center gap-2 text-2xl font-bold text-slate-900 dark:text-white">
                    <IconArrowsExchange size={28} className="text-primary-500" />
                    Buat Transfer Stok
                </h1>
                <p className="mt-1 text-sm text-slate-500 dark:text-slate-400">
                    Dari outlet <strong>{fromOutletName || "-"}</strong>.
                </p>
            </div>

            <form onSubmit={submit} className="grid gap-6 xl:grid-cols-[1fr_1.4fr]">
                <div className="space-y-6">
                    <div className="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                        <label className="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-300">
                            Outlet Tujuan
                        </label>
                        <select
                            value={data.to_outlet_id}
                            onChange={(event) =>
                                setData("to_outlet_id", event.target.value)
                            }
                            className="h-11 w-full rounded-xl border border-slate-200 bg-slate-50 px-4 text-sm text-slate-800 outline-none transition focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                        >
                            <option value="">Pilih outlet tujuan...</option>
                            {outlets.map((outlet) => (
                                <option key={outlet.id} value={outlet.id}>
                                    {outlet.name}
                                </option>
                            ))}
                        </select>
                        {errors.to_outlet_id && (
                            <p className="mt-1.5 text-xs text-danger-500">
                                {errors.to_outlet_id}
                            </p>
                        )}

                        <div className="mt-4">
                            <Textarea
                                label="Catatan"
                                placeholder="Contoh: pemerataan stok akhir bulan"
                                value={data.notes}
                                onChange={(event) =>
                                    setData("notes", event.target.value)
                                }
                                errors={errors.notes}
                                rows={4}
                            />
                        </div>
                    </div>

                    <div className="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                        <h2 className="mb-3 text-sm font-semibold text-slate-900 dark:text-white">
                            Cari Produk di Outlet Asal
                        </h2>
                        <div className="relative mb-3">
                            <input
                                type="text"
                                value={search}
                                onChange={(event) => setSearch(event.target.value)}
                                placeholder="Cari nama produk, barcode, atau SKU..."
                                className="h-11 w-full rounded-xl border border-slate-200 bg-slate-50 px-4 pr-11 text-sm text-slate-800 outline-none transition focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                            />
                            <div className="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-4 text-slate-400">
                                <IconSearch size={18} />
                            </div>
                        </div>

                        {hasSearch ? (
                            availableProducts.length > 0 ? (
                                <div className="max-h-80 space-y-2 overflow-y-auto pr-1 dashboard-scrollbar">
                                    {availableProducts.map((product) => (
                                        <button
                                            key={product.id}
                                            type="button"
                                            onClick={() => addItem(product)}
                                            className="flex w-full items-center justify-between gap-3 rounded-xl border border-slate-200 p-3 text-left transition hover:border-primary-300 hover:bg-primary-50/50 dark:border-slate-700 dark:hover:border-primary-700 dark:hover:bg-primary-950/20"
                                        >
                                            <div>
                                                <p className="text-sm font-medium text-slate-800 dark:text-slate-200">
                                                    {product.title}
                                                </p>
                                                <p className="text-xs text-slate-500 dark:text-slate-400">
                                                    Stok: {product.stock}
                                                </p>
                                            </div>
                                            <IconPlus
                                                size={18}
                                                className="text-primary-500"
                                            />
                                        </button>
                                    ))}
                                </div>
                            ) : (
                                <p className="text-sm text-slate-500 dark:text-slate-400">
                                    Tidak ada produk yang cocok.
                                </p>
                            )
                        ) : (
                            <p className="text-sm text-slate-500 dark:text-slate-400">
                                Ketik kata kunci untuk mencari produk.
                            </p>
                        )}
                    </div>
                </div>

                <div className="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                    <h2 className="mb-4 text-sm font-semibold text-slate-900 dark:text-white">
                        Item Transfer
                    </h2>

                    <Table>
                        <Table.Thead>
                            <tr>
                                <Table.Th>Produk</Table.Th>
                                <Table.Th>Stok Asal</Table.Th>
                                <Table.Th>Qty</Table.Th>
                                <Table.Th className="w-16 text-center">Hapus</Table.Th>
                            </tr>
                        </Table.Thead>
                        <Table.Tbody>
                            {items.length > 0 ? (
                                items.map((item) => (
                                    <tr key={item.product_id}>
                                        <Table.Td>{item.title}</Table.Td>
                                        <Table.Td>{item.stock}</Table.Td>
                                        <Table.Td>
                                            <input
                                                type="number"
                                                min="1"
                                                value={item.qty}
                                                onChange={(event) =>
                                                    updateQty(
                                                        item.product_id,
                                                        event.target.value
                                                    )
                                                }
                                                className="h-10 w-24 rounded-lg border border-slate-200 bg-slate-50 px-3 text-sm text-slate-800 outline-none transition focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                                            />
                                        </Table.Td>
                                        <Table.Td className="text-center">
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    removeItem(item.product_id)
                                                }
                                                className="inline-flex rounded-xl border border-slate-200 bg-slate-50 p-2 text-danger-500 transition hover:border-danger-300 dark:border-slate-700 dark:bg-slate-800"
                                            >
                                                <IconTrash size={16} />
                                            </button>
                                        </Table.Td>
                                    </tr>
                                ))
                            ) : (
                                <Table.Empty
                                    colSpan={4}
                                    message={
                                        <div className="text-slate-500 dark:text-slate-400">
                                            Belum ada produk ditambahkan.
                                        </div>
                                    }
                                />
                            )}
                        </Table.Tbody>
                    </Table>

                    <div className="mt-5 flex justify-end">
                        <Button
                            type="submit"
                            icon={<IconArrowsExchange size={18} />}
                            className="bg-primary-500 hover:bg-primary-600 text-white shadow-lg shadow-primary-500/30"
                            label={processing ? "Menyimpan..." : "Buat Transfer"}
                            disabled={processing}
                        />
                    </div>
                </div>
            </form>
        </>
    );
}

Create.layout = (page) => <DashboardLayout children={page} />;
