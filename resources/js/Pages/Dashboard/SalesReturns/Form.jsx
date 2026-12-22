import React, { useEffect, useMemo, useState } from "react";
import { Head, Link, router, useForm } from "@inertiajs/react";
import DashboardLayout from "@/Layouts/DashboardLayout";
import Button from "@/Components/Dashboard/Button";
import Table from "@/Components/Dashboard/Table";
import {
    IconArrowLeft,
    IconCheck,
    IconDeviceFloppy,
    IconPlus,
    IconSearch,
    IconTrash,
} from "@tabler/icons-react";
import toast from "react-hot-toast";

const formatCurrency = (value = 0) =>
    new Intl.NumberFormat("id-ID", {
        style: "currency",
        currency: "IDR",
        minimumFractionDigits: 0,
    }).format(value);

const formatDateTime = (value) =>
    value
        ? new Intl.DateTimeFormat("id-ID", {
              dateStyle: "medium",
              timeStyle: "short",
          }).format(new Date(value))
        : "-";

export default function SalesReturnForm({
    title,
    transaction,
    salesReturn = null,
    submitRoute,
    submitMethod = "post",
    canEdit = true,
    canComplete = false,
    completeRoute = null,
    canExchange = false,
    exchangeProducts = [],
    exchangeProductFilters = { search: "" },
}) {
    const exchangeAvailable =
        canExchange && transaction.payment_method !== "pay_later";

    const itemDefaults = useMemo(
        () =>
            transaction.details.map((detail) => ({
                transaction_detail_id: detail.id,
                qty_return: detail.draft_item?.qty_return ?? 0,
                return_reason: detail.draft_item?.return_reason ?? "",
                restock_to_inventory:
                    detail.draft_item?.restock_to_inventory ?? true,
            })),
        [transaction.details]
    );

    const exchangeItemDefaults = useMemo(
        () =>
            (transaction.draft_exchange_items || []).map((item) => ({
                product_id: item.product_id,
                title: item.product?.title || "-",
                unit_price: item.unit_price,
                qty: item.qty,
            })),
        [transaction.draft_exchange_items]
    );

    const resolveReturnType = () =>
        salesReturn?.return_type === "exchange" && exchangeAvailable
            ? "exchange"
            : salesReturn?.return_type && transaction.customer
              ? salesReturn.return_type
              : "refund_cash";

    const resolveExchangeRefundType = () =>
        salesReturn?.return_type === "exchange" &&
        Number(salesReturn?.credited_amount || 0) > 0
            ? "store_credit"
            : "refund_cash";

    const form = useForm({
        return_type: resolveReturnType(),
        notes: salesReturn?.notes ?? "",
        items: itemDefaults,
        exchange_items: exchangeItemDefaults,
        exchange_refund_type: resolveExchangeRefundType(),
    });

    form.transform((data) => ({
        ...data,
        exchange_items: data.exchange_items.map(({ product_id, qty }) => ({
            product_id,
            qty,
        })),
    }));

    useEffect(() => {
        form.setData({
            return_type: resolveReturnType(),
            notes: salesReturn?.notes ?? "",
            items: itemDefaults,
            exchange_items: exchangeItemDefaults,
            exchange_refund_type: resolveExchangeRefundType(),
        });
    }, [salesReturn, itemDefaults, exchangeItemDefaults]);

    const [exchangeSearch, setExchangeSearch] = useState(
        exchangeProductFilters.search || ""
    );

    useEffect(() => {
        setExchangeSearch(exchangeProductFilters.search || "");
    }, [exchangeProductFilters.search]);

    useEffect(() => {
        const timeoutId = setTimeout(() => {
            if (exchangeSearch === (exchangeProductFilters.search || "")) {
                return;
            }

            router.reload({
                data: { exchange_product_search: exchangeSearch },
                only: ["exchangeProducts", "exchangeProductFilters"],
                preserveState: true,
                preserveScroll: true,
            });
        }, 800);

        return () => clearTimeout(timeoutId);
    }, [exchangeSearch, exchangeProductFilters.search]);

    const addExchangeItem = (product) => {
        if (
            form.data.exchange_items.some(
                (item) => item.product_id === product.id
            )
        ) {
            toast.error("Barang pengganti sudah ada di daftar");
            return;
        }

        form.setData("exchange_items", [
            ...form.data.exchange_items,
            {
                product_id: product.id,
                title: product.title,
                unit_price: product.price,
                qty: 1,
            },
        ]);
    };

    const updateExchangeItemQty = (productId, qty) => {
        form.setData(
            "exchange_items",
            form.data.exchange_items.map((item) =>
                item.product_id === productId
                    ? { ...item, qty: Math.max(1, Number(qty) || 1) }
                    : item
            )
        );
    };

    const removeExchangeItem = (productId) => {
        form.setData(
            "exchange_items",
            form.data.exchange_items.filter(
                (item) => item.product_id !== productId
            )
        );
    };

    const itemStates = useMemo(() => {
        const itemMap = new Map(
            form.data.items.map((item) => [item.transaction_detail_id, item])
        );

        return transaction.details.map((detail) => {
            const current = itemMap.get(detail.id) ?? {
                qty_return: 0,
                return_reason: "",
                restock_to_inventory: true,
            };
            const qtyReturn = Number(current.qty_return || 0);
            const subtotal = qtyReturn * Number(detail.price || 0);

            return {
                ...detail,
                qty_return: qtyReturn,
                return_reason: current.return_reason || "",
                restock_to_inventory: Boolean(current.restock_to_inventory),
                subtotal,
            };
        });
    }, [form.data.items, transaction.details]);

    const exchangeItemStates = useMemo(
        () =>
            form.data.exchange_items.map((item) => ({
                ...item,
                subtotal: Number(item.qty || 0) * Number(item.unit_price || 0),
            })),
        [form.data.exchange_items]
    );

    const totalExchangeAmount = useMemo(
        () =>
            exchangeItemStates.reduce((carry, item) => carry + item.subtotal, 0),
        [exchangeItemStates]
    );

    const summary = useMemo(() => {
        const selectedItems = itemStates.filter((item) => item.qty_return > 0);
        const totalItems = selectedItems.reduce(
            (carry, item) => carry + item.qty_return,
            0
        );
        const totalAmount = selectedItems.reduce(
            (carry, item) => carry + item.subtotal,
            0
        );
        const restockQty = selectedItems.reduce(
            (carry, item) =>
                carry + (item.restock_to_inventory ? item.qty_return : 0),
            0
        );

        const effectiveReturnType =
            form.data.return_type === "exchange"
                ? "exchange"
                : !transaction.customer && form.data.return_type === "store_credit"
                  ? "refund_cash"
                  : form.data.return_type;

        let refundAmount = 0;
        let creditedAmount = 0;
        let extraPaymentAmount = 0;
        let receivableAfter = null;

        if (effectiveReturnType === "exchange") {
            const net = totalExchangeAmount - totalAmount;

            if (net > 0) {
                extraPaymentAmount = net;
            } else if (net < 0) {
                const settleType = transaction.customer
                    ? form.data.exchange_refund_type
                    : "refund_cash";

                if (settleType === "store_credit") {
                    creditedAmount = Math.abs(net);
                } else {
                    refundAmount = Math.abs(net);
                }
            }
        } else {
            let settlementAmount = 0;

            if (
                transaction.payment_method === "pay_later" &&
                transaction.receivable
            ) {
                receivableAfter = Math.max(
                    0,
                    Number(transaction.receivable.total || 0) - totalAmount
                );
                settlementAmount = Math.max(
                    0,
                    Number(transaction.receivable.paid || 0) - receivableAfter
                );
            } else if (transaction.payment_status === "paid") {
                settlementAmount = totalAmount;
            }

            refundAmount =
                effectiveReturnType === "refund_cash" ? settlementAmount : 0;
            creditedAmount =
                effectiveReturnType === "store_credit" ? settlementAmount : 0;
        }

        return {
            selectedItemsCount: selectedItems.length,
            totalItems,
            totalAmount,
            restockQty,
            receivableAfter,
            refundAmount,
            creditedAmount,
            extraPaymentAmount,
            hasSelectedItems:
                selectedItems.length > 0 &&
                (effectiveReturnType !== "exchange" ||
                    exchangeItemStates.length > 0),
        };
    }, [
        itemStates,
        exchangeItemStates,
        totalExchangeAmount,
        form.data.return_type,
        form.data.exchange_refund_type,
        transaction.customer,
        transaction.payment_method,
        transaction.payment_status,
        transaction.receivable,
    ]);

    const updateItem = (transactionDetailId, key, value) => {
        form.setData(
            "items",
            form.data.items.map((item) =>
                item.transaction_detail_id === transactionDetailId
                    ? { ...item, [key]: value }
                    : item
            )
        );
    };

    const submit = (event) => {
        event.preventDefault();

        form[submitMethod](submitRoute, {
            preserveScroll: true,
            onSuccess: () =>
                toast.success(
                    salesReturn ? "Draft retur diperbarui" : "Draft retur dibuat"
                ),
            onError: () => toast.error("Gagal menyimpan draft retur"),
        });
    };

    const complete = () => {
        router.post(
            completeRoute,
            {},
            {
                preserveScroll: true,
                onSuccess: () => toast.success("Retur penjualan diselesaikan"),
                onError: () => toast.error("Gagal menyelesaikan retur"),
            }
        );
    };

    return (
        <>
            <Head title={title} />

            <div className="space-y-6">
                <div className="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                    <div>
                        <Link
                            href={
                                salesReturn
                                    ? route("sales-returns.index")
                                    : route("transactions.history")
                            }
                            className="mb-3 inline-flex items-center gap-2 text-sm text-slate-500 hover:text-primary-600"
                        >
                            <IconArrowLeft size={16} />
                            {salesReturn
                                ? "Kembali ke daftar retur"
                                : "Kembali ke riwayat transaksi"}
                        </Link>
                        <h1 className="text-2xl font-bold text-slate-900 dark:text-white">
                            {title}
                        </h1>
                        <p className="mt-1 text-sm text-slate-500 dark:text-slate-400">
                            Invoice {transaction.invoice} •{" "}
                            {formatDateTime(transaction.created_at)}
                        </p>
                    </div>

                    {salesReturn && (
                        <div className="flex items-center gap-2">
                            <span
                                className={`inline-flex rounded-full px-3 py-1 text-xs font-semibold ${
                                    salesReturn.status === "completed"
                                        ? "bg-success-100 text-success-700 dark:bg-success-950/30 dark:text-success-400"
                                        : "bg-warning-100 text-warning-700 dark:bg-warning-950/30 dark:text-warning-400"
                                }`}
                            >
                                {salesReturn.status === "completed"
                                    ? "Completed"
                                    : "Draft"}
                            </span>
                            {salesReturn.completed_at && (
                                <span className="text-xs text-slate-500 dark:text-slate-400">
                                    {formatDateTime(salesReturn.completed_at)}
                                </span>
                            )}
                        </div>
                    )}
                </div>

                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                    <InfoCard
                        label="Pelanggan"
                        value={transaction.customer?.name || "Umum"}
                    />
                    <InfoCard
                        label="Metode Bayar"
                        value={transaction.payment_method
                            ?.replaceAll("_", " ")
                            .toUpperCase()}
                    />
                    <InfoCard
                        label="Total Transaksi"
                        value={formatCurrency(transaction.grand_total)}
                    />
                    <InfoCard
                        label="Nominal Retur"
                        value={formatCurrency(summary.totalAmount)}
                    />
                </div>

                <form
                    onSubmit={submit}
                    className="grid gap-6 xl:grid-cols-[1.7fr_1fr]"
                >
                    <div className="space-y-6">
                    <div className="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                        <div className="mb-4 flex items-center justify-between">
                            <h2 className="text-lg font-semibold text-slate-900 dark:text-white">
                                Item Retur
                            </h2>
                            {canEdit && (
                                <Button
                                    type="submit"
                                    icon={<IconDeviceFloppy size={18} />}
                                    className="bg-primary-500 text-white hover:bg-primary-600"
                                    label={salesReturn ? "Simpan Draft" : "Buat Draft"}
                                    disabled={form.processing}
                                />
                            )}
                        </div>

                        <Table>
                            <Table.Thead>
                                <tr>
                                    <Table.Th>Produk</Table.Th>
                                    <Table.Th>Qty Beli</Table.Th>
                                    <Table.Th>Sudah Retur</Table.Th>
                                    <Table.Th>Sisa</Table.Th>
                                    <Table.Th>Qty Retur</Table.Th>
                                    <Table.Th>Alasan</Table.Th>
                                    <Table.Th>Restock</Table.Th>
                                    <Table.Th>Subtotal</Table.Th>
                                </tr>
                            </Table.Thead>
                            <Table.Tbody>
                                {itemStates.map((item) => (
                                    <tr key={item.id}>
                                        <Table.Td>
                                            <div>
                                                <p className="font-medium text-slate-800 dark:text-slate-100">
                                                    {item.product?.title || "-"}
                                                </p>
                                                <p className="text-xs text-slate-500 dark:text-slate-400">
                                                    {item.product?.barcode ||
                                                        item.product?.sku ||
                                                        "-"}
                                                </p>
                                            </div>
                                        </Table.Td>
                                        <Table.Td>{item.qty}</Table.Td>
                                        <Table.Td>
                                            {item.returned_completed_qty}
                                        </Table.Td>
                                        <Table.Td>{item.remaining_returnable_qty}</Table.Td>
                                        <Table.Td>
                                            <input
                                                type="number"
                                                min="0"
                                                max={item.remaining_returnable_qty}
                                                value={item.qty_return}
                                                disabled={!canEdit}
                                                onChange={(event) =>
                                                    updateItem(
                                                        item.id,
                                                        "qty_return",
                                                        event.target.value
                                                    )
                                                }
                                                className="h-10 w-24 rounded-lg border border-slate-200 bg-slate-50 px-3 text-sm text-slate-800 outline-none transition focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 disabled:cursor-not-allowed disabled:opacity-60 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                                            />
                                        </Table.Td>
                                        <Table.Td>
                                            <input
                                                type="text"
                                                value={item.return_reason}
                                                disabled={!canEdit}
                                                onChange={(event) =>
                                                    updateItem(
                                                        item.id,
                                                        "return_reason",
                                                        event.target.value
                                                    )
                                                }
                                                placeholder="Alasan retur"
                                                className="h-10 min-w-48 rounded-lg border border-slate-200 bg-slate-50 px-3 text-sm text-slate-800 outline-none transition focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 disabled:cursor-not-allowed disabled:opacity-60 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                                            />
                                        </Table.Td>
                                        <Table.Td>
                                            <input
                                                type="checkbox"
                                                checked={item.restock_to_inventory}
                                                disabled={!canEdit}
                                                onChange={(event) =>
                                                    updateItem(
                                                        item.id,
                                                        "restock_to_inventory",
                                                        event.target.checked
                                                    )
                                                }
                                                className="h-4 w-4 rounded border-slate-300 text-primary-600 focus:ring-primary-500"
                                            />
                                        </Table.Td>
                                        <Table.Td>
                                            {formatCurrency(item.subtotal)}
                                        </Table.Td>
                                    </tr>
                                ))}
                            </Table.Tbody>
                        </Table>

                        {form.errors.items && (
                            <p className="mt-3 text-sm text-danger-600">
                                {form.errors.items}
                            </p>
                        )}
                    </div>

                    {form.data.return_type === "exchange" && (
                        <div className="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                            <h2 className="mb-4 text-lg font-semibold text-slate-900 dark:text-white">
                                Barang Pengganti
                            </h2>

                            {canEdit && (
                                <div className="mb-4">
                                    <div className="relative mb-3">
                                        <input
                                            type="text"
                                            value={exchangeSearch}
                                            onChange={(event) =>
                                                setExchangeSearch(event.target.value)
                                            }
                                            placeholder="Cari nama produk, barcode, atau SKU..."
                                            className="h-11 w-full rounded-xl border border-slate-200 bg-slate-50 px-4 pr-11 text-sm text-slate-800 outline-none transition focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                                        />
                                        <div className="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-4 text-slate-400">
                                            <IconSearch size={18} />
                                        </div>
                                    </div>

                                    {exchangeSearch.trim() !== "" && (
                                        exchangeProducts.length > 0 ? (
                                            <div className="max-h-56 space-y-2 overflow-y-auto pr-1 dashboard-scrollbar">
                                                {exchangeProducts.map((product) => (
                                                    <button
                                                        key={product.id}
                                                        type="button"
                                                        onClick={() => addExchangeItem(product)}
                                                        className="flex w-full items-center justify-between gap-3 rounded-xl border border-slate-200 p-3 text-left transition hover:border-primary-300 hover:bg-primary-50/50 dark:border-slate-700 dark:hover:border-primary-700 dark:hover:bg-primary-950/20"
                                                    >
                                                        <div>
                                                            <p className="text-sm font-medium text-slate-800 dark:text-slate-200">
                                                                {product.title}
                                                            </p>
                                                            <p className="text-xs text-slate-500 dark:text-slate-400">
                                                                Stok: {product.stock} •{" "}
                                                                {formatCurrency(product.price)}
                                                            </p>
                                                        </div>
                                                        <IconPlus size={18} className="text-primary-500" />
                                                    </button>
                                                ))}
                                            </div>
                                        ) : (
                                            <p className="text-sm text-slate-500 dark:text-slate-400">
                                                Tidak ada produk yang cocok.
                                            </p>
                                        )
                                    )}
                                </div>
                            )}

                            <Table>
                                <Table.Thead>
                                    <tr>
                                        <Table.Th>Produk</Table.Th>
                                        <Table.Th>Qty</Table.Th>
                                        <Table.Th>Harga</Table.Th>
                                        <Table.Th>Subtotal</Table.Th>
                                        <Table.Th className="w-16 text-center">Hapus</Table.Th>
                                    </tr>
                                </Table.Thead>
                                <Table.Tbody>
                                    {exchangeItemStates.length > 0 ? (
                                        exchangeItemStates.map((item) => (
                                            <tr key={item.product_id}>
                                                <Table.Td>{item.title}</Table.Td>
                                                <Table.Td>
                                                    <input
                                                        type="number"
                                                        min="1"
                                                        value={item.qty}
                                                        disabled={!canEdit}
                                                        onChange={(event) =>
                                                            updateExchangeItemQty(
                                                                item.product_id,
                                                                event.target.value
                                                            )
                                                        }
                                                        className="h-10 w-24 rounded-lg border border-slate-200 bg-slate-50 px-3 text-sm text-slate-800 outline-none transition focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 disabled:cursor-not-allowed disabled:opacity-60 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                                                    />
                                                </Table.Td>
                                                <Table.Td>
                                                    {formatCurrency(item.unit_price)}
                                                </Table.Td>
                                                <Table.Td>
                                                    {formatCurrency(item.subtotal)}
                                                </Table.Td>
                                                <Table.Td className="text-center">
                                                    {canEdit && (
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                removeExchangeItem(item.product_id)
                                                            }
                                                            className="inline-flex rounded-xl border border-slate-200 bg-slate-50 p-2 text-danger-500 transition hover:border-danger-300 dark:border-slate-700 dark:bg-slate-800"
                                                        >
                                                            <IconTrash size={16} />
                                                        </button>
                                                    )}
                                                </Table.Td>
                                            </tr>
                                        ))
                                    ) : (
                                        <Table.Empty
                                            colSpan={5}
                                            message={
                                                <div className="text-slate-500 dark:text-slate-400">
                                                    Belum ada barang pengganti ditambahkan.
                                                </div>
                                            }
                                        />
                                    )}
                                </Table.Tbody>
                            </Table>

                            {form.errors.exchange_items && (
                                <p className="mt-3 text-sm text-danger-600">
                                    {form.errors.exchange_items}
                                </p>
                            )}

                            <div className="mt-4">
                                <label className="mb-2 block text-sm font-medium text-slate-700 dark:text-slate-300">
                                    Jika Ada Kembalian
                                </label>
                                <select
                                    value={form.data.exchange_refund_type}
                                    disabled={!canEdit || !transaction.customer}
                                    onChange={(event) =>
                                        form.setData(
                                            "exchange_refund_type",
                                            event.target.value
                                        )
                                    }
                                    className="h-11 w-full rounded-xl border border-slate-200 bg-slate-50 px-4 text-sm text-slate-800 outline-none transition focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 disabled:cursor-not-allowed disabled:opacity-60 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                                >
                                    <option value="refund_cash">Refund Tunai</option>
                                    {transaction.customer && (
                                        <option value="store_credit">
                                            Saldo Toko / Credit
                                        </option>
                                    )}
                                </select>
                                {!transaction.customer && (
                                    <p className="mt-2 text-xs text-slate-500 dark:text-slate-400">
                                        Transaksi tanpa pelanggan hanya dapat
                                        memakai refund tunai bila ada kembalian.
                                    </p>
                                )}
                            </div>
                        </div>
                    )}
                    </div>

                    <div className="space-y-6">
                        <div className="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                            <h2 className="mb-4 text-lg font-semibold text-slate-900 dark:text-white">
                                Penyelesaian Retur
                            </h2>

                            <div className="space-y-4">
                                <div>
                                    <label className="mb-2 block text-sm font-medium text-slate-700 dark:text-slate-300">
                                        Metode Penyelesaian
                                    </label>
                                    <select
                                        value={form.data.return_type}
                                        disabled={
                                            !canEdit ||
                                            (!transaction.customer &&
                                                !exchangeAvailable)
                                        }
                                        onChange={(event) =>
                                            form.setData(
                                                "return_type",
                                                event.target.value
                                            )
                                        }
                                        className="h-11 w-full rounded-xl border border-slate-200 bg-slate-50 px-4 text-sm text-slate-800 outline-none transition focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 disabled:cursor-not-allowed disabled:opacity-60 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                                    >
                                        <option value="refund_cash">
                                            Refund Tunai
                                        </option>
                                        {transaction.customer && (
                                            <option value="store_credit">
                                                Saldo Toko / Credit
                                            </option>
                                        )}
                                        {exchangeAvailable && (
                                            <option value="exchange">
                                                Tukar Barang
                                            </option>
                                        )}
                                    </select>
                                    {!transaction.customer && (
                                        <p className="mt-2 text-xs text-slate-500 dark:text-slate-400">
                                            Transaksi tanpa pelanggan tidak
                                            dapat memakai saldo toko.
                                        </p>
                                    )}
                                    {canExchange && !exchangeAvailable && (
                                        <p className="mt-2 text-xs text-slate-500 dark:text-slate-400">
                                            Tukar barang tidak tersedia untuk
                                            transaksi bayar nanti (pay later).
                                        </p>
                                    )}
                                </div>

                                <div>
                                    <label className="mb-2 block text-sm font-medium text-slate-700 dark:text-slate-300">
                                        Catatan
                                    </label>
                                    <textarea
                                        rows={4}
                                        value={form.data.notes}
                                        disabled={!canEdit}
                                        onChange={(event) =>
                                            form.setData(
                                                "notes",
                                                event.target.value
                                            )
                                        }
                                        className="w-full rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-800 outline-none transition focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 disabled:cursor-not-allowed disabled:opacity-60 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                                        placeholder="Catatan retur"
                                    />
                                </div>
                            </div>
                        </div>

                        <div className="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                            <h2 className="mb-4 text-lg font-semibold text-slate-900 dark:text-white">
                                Preview Dampak
                            </h2>

                            <div className="space-y-3 text-sm text-slate-600 dark:text-slate-300">
                                <PreviewRow
                                    label="Item dipilih"
                                    value={`${summary.selectedItemsCount} produk`}
                                />
                                <PreviewRow
                                    label="Total qty retur"
                                    value={`${summary.totalItems} item`}
                                />
                                <PreviewRow
                                    label="Stok kembali"
                                    value={`${summary.restockQty} item`}
                                />
                                {form.data.return_type === "exchange" && (
                                    <PreviewRow
                                        label="Nilai barang pengganti"
                                        value={formatCurrency(totalExchangeAmount)}
                                    />
                                )}
                                <PreviewRow
                                    label="Refund"
                                    value={formatCurrency(summary.refundAmount)}
                                />
                                <PreviewRow
                                    label="Saldo toko"
                                    value={formatCurrency(
                                        summary.creditedAmount
                                    )}
                                />
                                {form.data.return_type === "exchange" && (
                                    <PreviewRow
                                        label="Tambahan bayar dari pelanggan"
                                        value={formatCurrency(
                                            summary.extraPaymentAmount
                                        )}
                                    />
                                )}
                                {transaction.receivable && (
                                    <>
                                        <PreviewRow
                                            label="Piutang saat ini"
                                            value={formatCurrency(
                                                transaction.receivable.total
                                            )}
                                        />
                                        <PreviewRow
                                            label="Piutang setelah retur"
                                            value={formatCurrency(
                                                summary.receivableAfter ?? 0
                                            )}
                                        />
                                    </>
                                )}
                                <PreviewRow
                                    label="Nominal retur"
                                    value={formatCurrency(summary.totalAmount)}
                                    strong
                                />
                            </div>

                            {canComplete && (
                                <div className="mt-5">
                                    <Button
                                        type="button"
                                        icon={<IconCheck size={18} />}
                                        className="w-full bg-success-500 text-white hover:bg-success-600 disabled:opacity-50"
                                        label="Selesaikan Retur"
                                        onClick={complete}
                                        disabled={
                                            !summary.hasSelectedItems ||
                                            form.processing ||
                                            form.isDirty
                                        }
                                    />
                                    {form.isDirty && (
                                        <p className="mt-2 text-xs text-warning-600">
                                            Simpan draft terlebih dulu sebelum
                                            menyelesaikan retur.
                                        </p>
                                    )}
                                </div>
                            )}
                        </div>
                    </div>
                </form>
            </div>
        </>
    );
}

function InfoCard({ label, value }) {
    return (
        <div className="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
            <p className="text-xs font-medium uppercase tracking-wide text-slate-500 dark:text-slate-400">
                {label}
            </p>
            <p className="mt-2 text-lg font-semibold text-slate-900 dark:text-white">
                {value}
            </p>
        </div>
    );
}

function PreviewRow({ label, value, strong = false }) {
    return (
        <div className="flex items-center justify-between gap-3">
            <span className="text-slate-500 dark:text-slate-400">{label}</span>
            <span
                className={
                    strong
                        ? "font-semibold text-slate-900 dark:text-white"
                        : "font-medium text-slate-800 dark:text-slate-200"
                }
            >
                {value}
            </span>
        </div>
    );
}

SalesReturnForm.layout = (page) => <DashboardLayout children={page} />;
