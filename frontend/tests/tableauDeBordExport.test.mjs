import assert from "node:assert/strict";
import test from "node:test";
import { createServer } from "vite";

test("export PNG : nom de fichier et pied d'image des tableaux de bord", async () => {
    const server = await createServer({ server: { middlewareMode: true }, appType: "custom" });
    try {
        const { nomFichier, piedImage } = await server.ssrLoadModule("/src/tableauDeBord/exportImage.ts");
        const date = new Date("2026-12-08T10:00:00Z");
        assert.equal(nomFichier("Équipements", "Coût d'achat par UMR / UAR", date), "socle_equipements_cout-d-achat-par-umr-uar_2026-12-08.png");
        assert.equal(nomFichier("Ressources humaines", "", date), "socle_ressources-humaines_graphique_2026-12-08.png");
        const pied = piedImage({ page: "Équipements", annee: 2025, selections: "UMR / UAR = GeoRessources" }, date);
        assert.match(pied, /Équipements/);
        assert.match(pied, /Année 2025/);
        assert.match(pied, /Sélections : UMR \/ UAR = GeoRessources/);
        assert.match(piedImage({ page: "Générale", annee: null, selections: "" }, date), /Dernière année disponible — Aucune sélection/);
    } finally {
        await server.close();
    }
});

test("moissonnage : le filtre Instance distingue les plateformes locales et distantes", async () => {
    const server = await createServer({ server: { middlewareMode: true }, appType: "custom" });
    try {
        const { DIMENSIONS_PLATEFORME, INSTANCE_LOCALE } = await server.ssrLoadModule("/src/tableauDeBord/modele.ts");
        const instance = DIMENSIONS_PLATEFORME.find((d) => d.cle === "p.instance");
        assert.deepEqual(instance.valeurs({ instance: null }), [INSTANCE_LOCALE]);
        assert.deepEqual(instance.valeurs({ instance: "socle.osu.example.org" }), ["socle.osu.example.org"]);
    } finally {
        await server.close();
    }
});
