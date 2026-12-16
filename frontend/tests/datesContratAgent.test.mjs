import assert from "node:assert/strict";
import test from "node:test";
import React from "react";
import { renderToStaticMarkup } from "react-dom/server";
import { createServer } from "vite";

test("les dates de contrat suivent le type de contrat", async () => {
    const server = await createServer({ server: { middlewareMode: true, hmr: false }, appType: "custom", optimizeDeps: { noDiscovery: true, include: [] } });
    try {
        const { AgentAdvancedFields } = await server.ssrLoadModule("/src/components/AgentAdvancedFields.tsx");
        const { datesContratPourEnregistrement, modifierDebutContrat, resetOnTypeContratChange } = await server.ssrLoadModule("/src/services/agentFormLogicService.ts");
        const { DictionnaireContext } = await server.ssrLoadModule("/src/context/dictionnaireContext.ts");
        const typeContrat = [{ id: 1, nom: "Statutaire" }, { id: 2, nom: "CDD" }, { id: 3, nom: "CDI" }];
        const dictionnaire = { typeContrat, employeur: [], unite: [], corps: [], bap: [], universite: [], cnu: [], sectionCnrs: [] };
        const agent = { nom: "Nom", prenom: "Prénom", email: "agent@example.test" };
        function rendu(dates, afficherDatesContrat = true) {
            return renderToStaticMarkup(React.createElement(DictionnaireContext.Provider, { value: dictionnaire },
                React.createElement(AgentAdvancedFields, {
                    value: { ...agent, ...dates }, onChange: () => {}, afficherDatesContrat,
                })));
        }

        for (const id of [1, 3]) {
            const sansFin = rendu({ type_contrat_id: id, date_debut_contrat: "2024-01-15" });
            assert.ok(sansFin.includes("Contrat sans date de fin."));
            assert.ok(!sansFin.includes("Date de fin du contrat"));
        }
        const datesInversees = rendu({ type_contrat_id: 2, date_debut_contrat: "2025-01-15", date_fin_contrat: "2024-01-15" });
        assert.ok(datesInversees.includes("ne peut pas précéder la date de début"));
        const datesEgales = rendu({ type_contrat_id: 2, date_debut_contrat: "2024-01-15", date_fin_contrat: "2024-01-15" });
        assert.ok(datesEgales.includes("doit être différente de sa date de début"));
        assert.ok(rendu({ type_contrat_id: 2 }).includes("Date de fin du contrat"));
        assert.ok(!rendu({}, false).includes("Date de début du contrat"));

        const contrat = { ...agent, type_contrat_id: 2, date_debut_contrat: "2024-01-15", date_fin_contrat: "2025-01-15" };
        const contratSansFin = resetOnTypeContratChange(contrat, 3, typeContrat, true);
        assert.equal(contratSansFin.date_fin_contrat, "2024-01-15");
        const debutModifie = modifierDebutContrat(contratSansFin, "2024-02-01", true);
        assert.equal(debutModifie.date_fin_contrat, "2024-02-01");
        assert.equal(modifierDebutContrat(contratSansFin, null, true).date_fin_contrat, null);
        assert.equal(resetOnTypeContratChange(debutModifie, 2, typeContrat, true).date_fin_contrat, null);
        assert.equal(modifierDebutContrat(contrat, "2024-02-01", false).date_fin_contrat, "2025-01-15");
        assert.equal(datesContratPourEnregistrement({ ...contrat, type_contrat_id: 1 }, typeContrat).date_fin_contrat, "2024-01-15");
        assert.equal(datesContratPourEnregistrement(contrat, typeContrat).date_fin_contrat, "2025-01-15");
    } finally {
        await server.close();
    }
});
