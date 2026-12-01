import assert from "node:assert/strict";
import test from "node:test";
import React from "react";
import { renderToStaticMarkup } from "react-dom/server";
import { FormProvider, useForm } from "react-hook-form";
import { createTheme, ThemeProvider } from "@mui/material/styles";
import { createServer } from "vite";

test("le rappel des k€ apparaît en couleur warning à partir de 1 000 sans masquer l'aide existante", async () => {
    const server = await createServer({ server: { middlewareMode: true }, appType: "custom" });
    try {
        const { default: MontantFonctionnement } = await server.ssrLoadModule("/src/components/formulairePlateforme/fonctionnement/MontantFonctionnement.tsx");
        function Formulaire({ montant }) {
            const form = useForm({ defaultValues: { cout: montant } });
            const theme = createTheme({ palette: { warning: { main: "#123456" } } });
            return React.createElement(ThemeProvider, { theme },
                React.createElement(FormProvider, form,
                    React.createElement(MontantFonctionnement, { name: "cout", label: "Coût", helperText: "Aide existante" })));
        }

        for (const [montant, rappelAttendu] of [[null, false], [999.99, false], [1000, true], [1000.5, true]]) {
            const html = renderToStaticMarkup(React.createElement(Formulaire, { montant }));
            assert.equal(html.includes("Attention : le montant est en k€"), rappelAttendu, `Montant : ${montant}`);
            assert.equal(html.includes("color:#123456"), rappelAttendu, `Couleur pour ${montant}`);
            assert.ok(html.includes("Aide existante"));
        }
    } finally {
        await server.close();
    }
});
