import assert from "node:assert/strict";
import test from "node:test";
import React from "react";
import { renderToStaticMarkup } from "react-dom/server";
import { FormProvider, useForm } from "react-hook-form";
import { createServer } from "vite";

test("le select et les cartes utilisent les libellés du dictionnaire", async () => {
    const server = await createServer({ server: { middlewareMode: true, hmr: false }, appType: "custom", optimizeDeps: { noDiscovery: true, include: [] } });
    try {
        const { default: AccessibiliteInstrument } = await server.ssrLoadModule("/src/components/formulairePlateforme/equipements/AccessibiliteInstrument.tsx");
        const { DictionnaireContext } = await server.ssrLoadModule("/src/context/dictionnaireContext.ts");
        const options = [
            { value: "code_1", label: "Libellé modifié côté serveur" },
            { value: "code_2", label: "Autre libellé" },
        ];
        function Champ({ valeur, statut }) {
            const form = useForm({ defaultValues: { accessibilite: valeur } });
            return React.createElement(DictionnaireContext.Provider, { value: {
                accessibilitesInstrument: statut === "pret" ? options : [],
                accessibilitesInstrumentStatut: statut,
            } }, React.createElement(FormProvider, form, React.createElement(AccessibiliteInstrument)));
        }

        const selection = renderToStaticMarkup(React.createElement(Champ, { valeur: "code_1", statut: "pret" }));
        assert.ok(selection.includes("Libellé modifié côté serveur"));
        assert.ok(selection.includes('value="code_1"'));
        const echec = renderToStaticMarkup(React.createElement(Champ, { valeur: "code_1", statut: "erreur" }));
        assert.ok(echec.includes("Impossible de charger les options"));
        assert.ok(echec.includes('value="code_1"'));
        const inconnue = renderToStaticMarkup(React.createElement(Champ, { valeur: "ancien_code", statut: "pret" }));
        assert.ok(inconnue.includes("Cette valeur n&#x27;est plus disponible"));
        assert.ok(inconnue.includes('value="ancien_code"'));
        const chargement = renderToStaticMarkup(React.createElement(Champ, { valeur: null, statut: "chargement" }));
        assert.ok(chargement.includes("Chargement des options"));

        const { default: OperateurInstrument } = await server.ssrLoadModule("/src/components/formulairePlateforme/equipements/OperateurInstrument.tsx");
        function ChampOperateur({ valeur, statut }) {
            const form = useForm({ defaultValues: { operateur: valeur } });
            return React.createElement(DictionnaireContext.Provider, { value: {
                operateursInstrument: statut === "pret" ? [{ value: "interne_umr", label: "Interne UMR" }] : [],
                operateursInstrumentStatut: statut,
            } }, React.createElement(FormProvider, form, React.createElement(OperateurInstrument)));
        }

        const operateur = renderToStaticMarkup(React.createElement(ChampOperateur, { valeur: "interne_umr", statut: "pret" }));
        assert.ok(operateur.includes("Interne UMR"));
        assert.ok(operateur.includes('value="interne_umr"'));
        const erreurOperateur = renderToStaticMarkup(React.createElement(ChampOperateur, { valeur: "interne_umr", statut: "erreur" }));
        assert.ok(erreurOperateur.includes("Impossible de charger les options d&#x27;opérateur"));
        assert.ok(erreurOperateur.includes('value="interne_umr"'));

        const { EquipementActuels } = await server.ssrLoadModule("/src/components/formulairePlateforme/equipements/EquipementsActuels.tsx");
        const { EquipementFuturs } = await server.ssrLoadModule("/src/components/formulairePlateforme/equipements/EquipementsFuturs.tsx");
        function Cartes({ valeur, statut, dictionnaire, valeurOperateur, statutOperateur = "pret" }) {
            const form = useForm({ defaultValues: {
                dictionnaire,
                instruments: [false, true].map((futur) => ({
                    id: futur ? 2 : 1, futur, nom: "Instrument", accessibilite: valeur, operateur: valeurOperateur, source_financement: [],
                })),
            } });
            return React.createElement(DictionnaireContext.Provider, { value: {
                accessibilitesInstrument: options,
                accessibilitesInstrumentStatut: statut,
                operateursInstrument: [{ value: "interne_umr", label: "Interne UMR" }],
                operateursInstrumentStatut: statutOperateur,
                employeur: [],
                sourcesFinancement: [],
                operations: [],
            } }, React.createElement(FormProvider, form,
                React.createElement(EquipementActuels), React.createElement(EquipementFuturs)));
        }

        for (const [valeur, statut, dictionnaire, attendu] of [
            ["code_1", "pret", undefined, "Libellé modifié côté serveur"],
            ["code_1", "pret", { accessibilites_instrument: { code_1: "Libellé distant" } }, "Libellé distant"],
            ["code_1", "pret", {}, "Libellé modifié côté serveur"],
            ["code_inconnu", "pret", undefined, "Accessibilité inconnue (code_inconnu)"],
            ["code_1", "chargement", undefined, "Chargement..."],
            ["code_1", "erreur", undefined, "Accessibilité indisponible"],
            [null, "pret", undefined, "Non renseigné"],
        ]) {
            const html = renderToStaticMarkup(React.createElement(Cartes, { valeur, statut, dictionnaire }));
            const champs = html.split(">Accessibilité</p>").slice(1);
            assert.equal(champs.length, 2);
            for (const champ of champs) {
                assert.ok(champ.split("</p>")[0].includes(`>${attendu}`), attendu);
            }
        }

        for (const [valeurOperateur, statutOperateur, dictionnaire, attendu] of [
            ["interne_umr", "pret", undefined, "Interne UMR"],
            ["interne_umr", "pret", { operateurs_instrument: { interne_umr: "Libellé distant" } }, "Libellé distant"],
            ["interne_umr", "pret", {}, "Interne UMR"],
            ["autre", "pret", undefined, "Opérateur inconnu (autre)"],
            ["interne_umr", "chargement", undefined, "Chargement..."],
            ["interne_umr", "erreur", undefined, "Opérateur indisponible"],
            [null, "pret", undefined, "Non renseigné"],
        ]) {
            const html = renderToStaticMarkup(React.createElement(Cartes, {
                valeur: null, statut: "pret", valeurOperateur, statutOperateur, dictionnaire,
            }));
            const champs = html.split(">Opérateur</p>").slice(1);
            assert.equal(champs.length, 2);
            for (const champ of champs) {
                assert.ok(champ.split("</p>")[0].includes(`>${attendu}`), attendu);
            }
        }
    } finally {
        await server.close();
    }
});
