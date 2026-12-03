import assert from "node:assert/strict";
import test from "node:test";
import React from "react";
import { renderToStaticMarkup } from "react-dom/server";
import { MemoryRouter } from "react-router-dom";
import { createServer } from "vite";

test("la connexion fédérée est affichée uniquement si elle est activée", async () => {
    const previousWindow = globalThis.window;
    try {
        for (const [value, expected] of [["true", true], ["false", false], [undefined, false]]) {
            globalThis.window = { APP_CONFIG: { FEDE_ACTIVE: value } };
            const server = await createServer({
                server: { middlewareMode: true },
                appType: "custom",
                optimizeDeps: { noDiscovery: true },
            });
            try {
                const { default: Connexion } = await server.ssrLoadModule("/src/pages/Connexion.tsx");
                const html = renderToStaticMarkup(React.createElement(MemoryRouter, null, React.createElement(Connexion)));
                assert.equal(html.includes("Se connecter avec votre établissement"), expected, `FEDE_ACTIVE=${value}`);
                assert.equal(html.includes("ou avec un compte"), expected, `FEDE_ACTIVE=${value}`);
                assert.ok(html.includes('name="email"'));
                assert.ok(html.includes('name="password"'));
            } finally {
                await server.close();
            }
        }
    } finally {
        if (previousWindow === undefined) delete globalThis.window;
        else globalThis.window = previousWindow;
    }
});
