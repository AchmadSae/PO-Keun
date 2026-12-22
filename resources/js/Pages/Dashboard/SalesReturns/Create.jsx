import React from "react";
import SalesReturnForm from "./Form";

export default function Create({
    transaction,
    canExchange = false,
    exchangeProducts = [],
    exchangeProductFilters = { search: "" },
}) {
    return (
        <SalesReturnForm
            title="Buat Retur Penjualan"
            transaction={transaction}
            submitRoute={route("sales-returns.store", transaction.id)}
            submitMethod="post"
            canEdit
            canExchange={canExchange}
            exchangeProducts={exchangeProducts}
            exchangeProductFilters={exchangeProductFilters}
        />
    );
}

Create.layout = SalesReturnForm.layout;
