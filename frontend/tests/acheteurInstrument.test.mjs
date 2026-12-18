import assert from "node:assert/strict";
import test from "node:test";
import React from "react";
import { renderToStaticMarkup } from "react-dom/server";
import { FormProvider, useForm } from "react-hook-form";
import { createServer } from "vite";

test("les cartes affichent le nombre et le libellé de l'acheteur local ou distant", async () => {
    const server = await createServer({ server: { middlewareMode: true, hmr: false }, appType: "custom", optimizeDeps: { noDiscovery: true, include: [] } });
    try {
        const { EquipementActuels } = await server.ssrLoadModule("/src/components/formulairePlateforme/equipements/EquipementsActuels.tsx");
        const { EquipementFuturs } = await server.ssrLoadModule("/src/components/formulairePlateforme/equipements/EquipementsFuturs.tsx");
        const { DictionnaireContext } = await server.ssrLoadModule("/src/context/dictionnaireContext.ts");
        const dictionnaireLocal = {
            employeur: [{ id: 1, nom: "Employeur local", acronyme: "EL" }],
            sourcesFinancement: [],
            operations: [],
            accessibilitesInstrument: [],
            accessibilitesInstrumentStatut: "pret",
        };

        function Cartes({ dictionnaire, acheteurId }) {
            const form = useForm({ defaultValues: {
                dictionnaire,
                instruments: [false, true].map((futur) => ({
                    id: futur ? 2 : 1, futur, nom: "Instrument", nombre: futur ? 7 : 3, acheteur_id: acheteurId, source_financement: [],
                })),
            } });
            return React.createElement(DictionnaireContext.Provider, { value: dictionnaireLocal },
                React.createElement(FormProvider, form,
                    React.createElement(EquipementActuels),
                    React.createElement(EquipementFuturs)));
        }

        for (const [dictionnaire, acheteurId, attendu] of [
            [undefined, 1, "EL - Employeur local"],
            [{ employeurs: { 1: { id: 1, nom: "Employeur distant", acronyme: "ED" } } }, 1, "ED - Employeur distant"],
            [{ employeurs: {} }, 1, "Acheteur inconnu"],
            [undefined, null, "Non renseigné"],
        ]) {
            const html = renderToStaticMarkup(React.createElement(Cartes, { dictionnaire, acheteurId }));
            assert.ok(html.includes("Nombre: 3"));
            assert.ok(html.includes("Nombre: 7"));
            const acheteurs = html.split(">Acheteur</p>").slice(1);
            assert.equal(acheteurs.length, 2);
            for (const acheteur of acheteurs) {
                assert.ok(acheteur.split("</p>")[0].includes(`>${attendu}`), attendu);
            }
        }
    } finally {
        await server.close();
    }
});
