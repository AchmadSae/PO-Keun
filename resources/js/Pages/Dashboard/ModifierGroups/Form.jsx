import React from "react";
import { Head, useForm } from "@inertiajs/react";
import Button from "@/Components/Dashboard/Button";
import { IconArrowLeft, IconDeviceFloppy, IconPlus, IconTrash } from "@tabler/icons-react";

function InputError({ message }) {
    if (!message) return null;
    return <p className="mt-1 text-xs text-rose-500">{message}</p>;
}

function CardSection({ title, description, children }) {
    return (
        <section className="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
            <div className="mb-4">
                <h2 className="text-lg font-semibold text-slate-900 dark:text-white">{title}</h2>
                {description && (
                    <p className="text-sm text-slate-500 dark:text-slate-400">{description}</p>
                )}
            </div>
            {children}
        </section>
    );
}

export default function Form({ mode = "create", group = null, products = [] }) {
    const isEdit = mode === "edit";
    const { data, setData, post, put, processing, errors } = useForm({
        name: group?.name ?? "",
        min_select: String(group?.min_select ?? 0),
        max_select: String(group?.max_select ?? 1),
        is_required: Boolean(group?.is_required ?? false),
        modifiers: group?.modifiers?.length
            ? group.modifiers.map((modifier) => ({
                  name: modifier.name,
                  price_delta: String(modifier.price_delta),
                  is_active: Boolean(modifier.is_active ?? true),
              }))
            : [{ name: "", price_delta: "0", is_active: true }],
        product_ids: group?.product_ids?.map(String) ?? [],
    });

    const submit = (event) => {
        event.preventDefault();

        if (isEdit) {
            put(route("modifier-groups.update", group.id));
            return;
        }

        post(route("modifier-groups.store"));
    };

    const updateModifier = (index, field, value) => {
        const next = [...data.modifiers];
        next[index] = { ...next[index], [field]: value };
        setData("modifiers", next);
    };

    const addModifier = () => {
        setData("modifiers", [...data.modifiers, { name: "", price_delta: "0", is_active: true }]);
    };

    const removeModifier = (index) => {
        setData(
            "modifiers",
            data.modifiers.filter((_, current) => current !== index)
        );
    };

    const toggleProduct = (productId) => {
        const id = String(productId);
        const next = data.product_ids.includes(id)
            ? data.product_ids.filter((value) => value !== id)
            : [...data.product_ids, id];

        setData("product_ids", next);
    };

    return (
        <>
            <Head title={isEdit ? "Edit Grup Modifier" : "Tambah Grup Modifier"} />

            <div className="w-full">
                <div className="mb-6">
                    <Button
                        type="link"
                        href={route("modifier-groups.index")}
                        icon={<IconArrowLeft size={18} />}
                        className="mb-3 border-none bg-transparent px-0 text-slate-500 shadow-none hover:bg-transparent hover:text-primary-600 dark:text-slate-400"
                        label="Kembali ke Modifier"
                    />
                    <h1 className="text-2xl font-bold text-slate-900 dark:text-white">
                        {isEdit ? "Edit Grup Modifier" : "Tambah Grup Modifier"}
                    </h1>
                    <p className="text-sm text-slate-500 dark:text-slate-400">
                        Grup pilihan tambahan untuk produk, misalnya "Level Gula" atau "Topping".
                    </p>
                </div>

                <form onSubmit={submit} className="space-y-6">
                    <CardSection
                        title="Informasi Grup"
                        description="Nama grup dan aturan berapa banyak pilihan yang boleh/harus diambil."
                    >
                        <div className="grid gap-4 md:grid-cols-2">
                            <div className="md:col-span-2">
                                <label className="mb-2 block text-sm font-medium text-slate-700 dark:text-slate-300">
                                    Nama Grup
                                </label>
                                <input
                                    type="text"
                                    value={data.name}
                                    onChange={(event) => setData("name", event.target.value)}
                                    className="h-11 w-full rounded-xl border border-slate-200 bg-slate-50 px-4 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                                    placeholder="Level Gula"
                                />
                                <InputError message={errors.name} />
                            </div>
                            <div>
                                <label className="mb-2 block text-sm font-medium text-slate-700 dark:text-slate-300">
                                    Minimal Pilihan
                                </label>
                                <input
                                    type="number"
                                    min="0"
                                    value={data.min_select}
                                    onChange={(event) => setData("min_select", event.target.value)}
                                    className="h-11 w-full rounded-xl border border-slate-200 bg-slate-50 px-4 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                                />
                                <InputError message={errors.min_select} />
                            </div>
                            <div>
                                <label className="mb-2 block text-sm font-medium text-slate-700 dark:text-slate-300">
                                    Maksimal Pilihan
                                </label>
                                <input
                                    type="number"
                                    min="1"
                                    value={data.max_select}
                                    onChange={(event) => setData("max_select", event.target.value)}
                                    className="h-11 w-full rounded-xl border border-slate-200 bg-slate-50 px-4 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                                />
                                <InputError message={errors.max_select} />
                            </div>
                            <label className="flex items-center gap-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm font-medium dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 md:col-span-2">
                                <input
                                    type="checkbox"
                                    checked={data.is_required}
                                    onChange={(event) => setData("is_required", event.target.checked)}
                                />
                                Pelanggan wajib memilih dari grup ini
                            </label>
                        </div>
                    </CardSection>

                    <CardSection
                        title="Pilihan Modifier"
                        description="Setiap pilihan boleh menambah atau mengurangi harga produk."
                    >
                        <div className="space-y-3">
                            {data.modifiers.map((row, index) => (
                                <div
                                    key={`modifier-${index}`}
                                    className="grid gap-3 rounded-2xl border border-slate-200 bg-slate-50 p-4 md:grid-cols-[1fr_160px_120px_48px] dark:border-slate-700 dark:bg-slate-800"
                                >
                                    <input
                                        type="text"
                                        value={row.name}
                                        onChange={(event) => updateModifier(index, "name", event.target.value)}
                                        className="h-11 rounded-xl border border-slate-200 bg-white px-4 text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200"
                                        placeholder="Nama modifier"
                                    />
                                    <input
                                        type="number"
                                        value={row.price_delta}
                                        onChange={(event) => updateModifier(index, "price_delta", event.target.value)}
                                        className="h-11 rounded-xl border border-slate-200 bg-white px-4 text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200"
                                        placeholder="Selisih harga"
                                    />
                                    <label className="flex h-11 items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">
                                        <input
                                            type="checkbox"
                                            checked={row.is_active}
                                            onChange={(event) => updateModifier(index, "is_active", event.target.checked)}
                                        />
                                        Aktif
                                    </label>
                                    <button
                                        type="button"
                                        onClick={() => removeModifier(index)}
                                        className="inline-flex h-11 items-center justify-center rounded-xl border border-rose-200 bg-rose-50 text-rose-600 dark:border-rose-900/50 dark:bg-rose-950/40"
                                    >
                                        <IconTrash size={16} />
                                    </button>
                                </div>
                            ))}
                            <button
                                type="button"
                                onClick={addModifier}
                                className="inline-flex items-center gap-2 rounded-xl border border-slate-200 px-4 py-2 text-sm font-medium text-slate-700 dark:border-slate-700 dark:text-slate-200"
                            >
                                <IconPlus size={16} />
                                Tambah Modifier
                            </button>
                            <InputError message={errors.modifiers} />
                        </div>
                    </CardSection>

                    <CardSection
                        title="Produk Terkait"
                        description="Produk yang menampilkan grup modifier ini di menu."
                    >
                        <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                            {products.map((product) => {
                                const checked = data.product_ids.includes(String(product.id));

                                return (
                                    <label
                                        key={product.id}
                                        className="flex items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                                    >
                                        <input
                                            type="checkbox"
                                            checked={checked}
                                            onChange={() => toggleProduct(product.id)}
                                        />
                                        {product.title}
                                    </label>
                                );
                            })}
                        </div>
                    </CardSection>

                    <div className="flex flex-col gap-3 border-t border-slate-200 pt-4 sm:flex-row sm:items-center sm:justify-between dark:border-slate-800">
                        <Button
                            type="link"
                            href={route("modifier-groups.index")}
                            className="border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200"
                            label="Batal"
                        />
                        <button
                            type="submit"
                            disabled={processing}
                            className="inline-flex items-center justify-center gap-2 rounded-xl bg-primary-500 px-5 py-2.5 font-medium text-white hover:bg-primary-600 disabled:opacity-50"
                        >
                            <IconDeviceFloppy size={18} />
                            {processing ? "Menyimpan..." : "Simpan Grup"}
                        </button>
                    </div>
                </form>
            </div>
        </>
    );
}
