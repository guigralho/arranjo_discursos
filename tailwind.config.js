const defaultTheme = require("tailwindcss/defaultTheme");

/** @type {import('tailwindcss').Config} */
module.exports = {
    darkMode: "class",
    content: [
        "./vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php",
        "./storage/framework/views/*.php",
        "./resources/views/**/*.blade.php",
        "./resources/js/**/*.vue",
        "./resources/js/**/*.js",
        "./node_modules/flowbite/**/*.js",
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ["Instrument Sans", ...defaultTheme.fontFamily.sans],
                display: ["Fraunces", ...defaultTheme.fontFamily.serif],
            },
            colors: {
                pine: {
                    50: "#f0f8f9",
                    100: "#deeff2",
                    200: "#b4e4ee",
                    300: "#77daee",
                    400: "#33c8e6",
                    500: "#18a7c3",
                    600: "#14889f",
                    700: "#107084",
                    800: "#0d5968",
                    900: "#0a4652",
                    950: "#06272d",
                },
                clay: {
                    50: "#faf6f0",
                    100: "#f3ebdd",
                    200: "#f1dab1",
                    300: "#f6c674",
                    400: "#f2ab31",
                    500: "#d88e0e",
                    600: "#b1740b",
                    700: "#905e09",
                    800: "#734c07",
                    900: "#5b3c06",
                    950: "#352303",
                },
                stone: {
                    50: "#f9fafb",
                    100: "#f3f5f6",
                    200: "#e2e7e9",
                    300: "#cdd6da",
                    400: "#92a5af",
                    500: "#667e8a",
                    600: "#485861",
                    700: "#38464c",
                    800: "#1f292d",
                    900: "#151b1e",
                    950: "#080b0c",
                },
            },
            boxShadow: {
                float: "0 12px 32px -12px rgb(28 25 23 / 0.25), 0 2px 6px -2px rgb(28 25 23 / 0.08)",
            },
        },
    },

    plugins: [require("@tailwindcss/forms"), require("flowbite/plugin")],
};
