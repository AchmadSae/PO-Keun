import React from "react";
import { Toaster } from "react-hot-toast";
import { useTheme } from "@/Context/ThemeSwitcherContext";

/** The one toast container of the app, mounted in app.jsx so pages without a layout have it too. */
export default function AppToaster() {
    const { darkMode } = useTheme();

    return (
        <Toaster
            position="top-right"
            containerClassName="print:hidden"
            toastOptions={{
                className: "text-sm",
                duration: 3000,
                style: {
                    background: darkMode ? "#1e293b" : "#fff",
                    color: darkMode ? "#f1f5f9" : "#1e293b",
                    border: `1px solid ${darkMode ? "#334155" : "#e2e8f0"}`,
                    borderRadius: "12px",
                },
            }}
        />
    );
}
