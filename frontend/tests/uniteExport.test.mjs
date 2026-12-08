import assert from "node:assert/strict";
import test from "node:test";
import { createServer } from "vite";

test("les unités distantes utilisent le format des unités locales même si des champs manquent", async () => {
    const server = await createServer({ server: { middlewareMode: true }, appType: "custom" });
    try {
        const { formatUniteLabel } = await server.ssrLoadModule("/src/services/formatLabelService.ts");
        assert.equal(formatUniteLabel({ nom: "Laboratoire", acronyme: "LAB", codeUnite: "UMR 123" }), "LAB - Laboratoire (UMR 123)");
        assert.equal(formatUniteLabel({ nom: "Laboratoire", acronyme: null, codeUnite: "UMR 123" }), "Laboratoire (UMR 123)");
        assert.equal(formatUniteLabel({ nom: "Laboratoire" }), "Laboratoire");
    } finally {
        await server.close();
    }
});
