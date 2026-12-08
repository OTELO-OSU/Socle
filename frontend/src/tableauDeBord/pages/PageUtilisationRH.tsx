import { useMemo, useState } from "react";
import { Panneau, TableDonnees } from "../composants/Panneaux";
import { BarresEmpilees, Nuage } from "../composants/Graphiques";
import { vueSeries } from "../composants/vues";
import { ChoixBoutons } from "../composants/Filtres";
import { Grille } from "../composants/Grille";
import { compterDistinct, domaine, enquetesFiltrees, formatNombre, regrouper, somme, type Contexte } from "../modele";
import { AUTRES, NON_RENSEIGNE } from "../palette";
import { AucuneEnquete } from "./communEnquete";
import { couleurTypes, libellePlateforme, ordonnerTypes } from "../enquete";
import { couleurLegendeRH, LEGENDES_RH, personnelsFiltres, valeurLegendeRH, type LegendeRH } from "../rh";
import type { Cle } from "../types";

export default function PageUtilisationRH({ ctx }: { ctx: Contexte }) {
    const { donnees, filtres } = ctx;
    const [legende, setLegende] = useState<LegendeRH>("unite");
    const enquetes = useMemo(() => enquetesFiltrees(ctx), [ctx]);
    const personnels = useMemo(() => personnelsFiltres(ctx), [ctx]);
    const legendes = LEGENDES_RH.filter((l) => l.valeur !== "plateforme" && (l.valeur !== "genre" || donnees.meta.donneesRhSensibles));
    const legendeActive = LEGENDES_RH.find((l) => l.valeur === legende)!;

    // Utilisateurs par plateforme et par type
    const utilisateurs = useMemo(() => {
        const totaux = compterDistinct(enquetes, (s) => [libellePlateforme(s, ctx)], (s) => s.reponse);
        const categories = [...totaux.entries()].sort((a, b) => b[1] - a[1]).map(([p]) => p);
        const types = ordonnerTypes([...new Set(enquetes.map((s) => s.typeUtilisateur ?? NON_RENSEIGNE))]);
        const series = types.map((t) => {
            const m = compterDistinct(enquetes.filter((s) => (s.typeUtilisateur ?? NON_RENSEIGNE) === t), (s) => [libellePlateforme(s, ctx)], (s) => s.reponse);
            return { libelle: t, couleur: couleurTypes(t), valeurs: categories.map((c) => m.get(c) ?? 0) };
        });
        return { categories, series, totaux };
    }, [enquetes, ctx]);

    // Personnel par plateforme, empilé selon la légende
    const domaineLegende = useMemo(() => domaine(donnees.personnels, (r) => [valeurLegendeRH(r, legende, ctx)]),
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [donnees, legende]);
    const couleurLegende = useMemo(() => couleurLegendeRH(legende, domaineLegende, ctx), [legende, domaineLegende, ctx]);
    const personnel = useMemo(() => {
        const nom = (id: Cle) => ctx.plateformesParId.get(id)?.nom ?? NON_RENSEIGNE;
        const totaux = compterDistinct(personnels, (r) => [nom(r.plateformeId)], (r) => r.personne);
        const categories = [...totaux.entries()].sort((a, b) => b[1] - a[1]).map(([p]) => p);
        const groupes = [...new Set(personnels.map((r) => regrouper(valeurLegendeRH(r, legende, ctx), domaineLegende)))];
        const ordre = [...domaineLegende, AUTRES];
        groupes.sort((a, b) => ordre.indexOf(a) - ordre.indexOf(b));
        const series = groupes.map((g) => {
            const m = compterDistinct(personnels.filter((r) => regrouper(valeurLegendeRH(r, legende, ctx), domaineLegende) === g), (r) => [nom(r.plateformeId)], (r) => r.personne);
            return { libelle: g, couleur: couleurLegende(g), valeurs: categories.map((c) => m.get(c) ?? 0) };
        });
        return { categories, series };
    }, [personnels, legende, ctx, domaineLegende, couleurLegende]);

    // Nuage : utilisateurs (enquête) x ETP (Socle) par plateforme
    const couleurUnite = ctx.couleurUnite;
    const points = useMemo(() => ctx.plateformes.map((p) => ({
        libelle: p.nom,
        groupe: p.unite,
        x: utilisateurs.totaux.get(p.nom) ?? 0,
        y: somme(personnels.filter((r) => r.plateformeId === p.id), (r) => r.etp),
    })).filter((p) => p.x > 0 || p.y > 0), [ctx.plateformes, utilisateurs, personnels]);

    const tableUtilisateurs = useMemo(() => {
        const m = compterDistinct(enquetes, (s) => [`${s.laboratoire ?? NON_RENSEIGNE}|${s.typeUtilisateur ?? NON_RENSEIGNE}`], (s) => s.reponse);
        return [...m.entries()].map(([k, n]) => { const [labo, type] = k.split("|"); return { labo, type, n }; });
    }, [enquetes]);
    const tablePersonnel = useMemo(() => {
        const m = compterDistinct(personnels, (r) => [[ctx.plateformesParId.get(r.plateformeId)?.unite ?? NON_RENSEIGNE, r.statut ?? NON_RENSEIGNE, r.corps ?? NON_RENSEIGNE, r.bap ?? NON_RENSEIGNE].join("|")], (r) => r.personne);
        return [...m.entries()].map(([k, n]) => { const [unite, statut, corps, bap] = k.split("|"); return { unite, statut, corps, bap, n }; });
    }, [personnels, ctx]);

    return (
        <>
            <AucuneEnquete ctx={ctx} />
            <Panneau titre="Catégorie d'utilisateurs par plateforme" sousTitre="Répondants distincts à l'enquête — cliquez sur une barre pour filtrer la plateforme"
                vueTableau={vueSeries(utilisateurs.categories, utilisateurs.series, "Plateforme")}>
                <BarresEmpilees categories={utilisateurs.categories} series={utilisateurs.series} hauteur={360}
                    selectionCategories={filtres["p.plateforme"]} onCategorie={(c) => c !== NON_RENSEIGNE && ctx.basculer("p.plateforme", c)} />
            </Panneau>
            <Panneau titre="Personnel par plateforme" sousTitre="Personnes déclarées dans Socle"
                actions={<ChoixBoutons libelle="Légende" options={legendes} valeur={legendes.some((l) => l.valeur === legende) ? legende : "unite"} onChange={setLegende} />}
                vueTableau={vueSeries(personnel.categories, personnel.series, "Plateforme")}>
                <BarresEmpilees categories={personnel.categories} series={personnel.series} hauteur={340}
                    selectionCategories={filtres["p.plateforme"]} selectionSeries={filtres[legendeActive.cle]} onCategorie={(c) => ctx.basculer("p.plateforme", c)} />
            </Panneau>
            <Grille colonnes={3}>
                <Panneau titre="Utilisateurs et ETP par plateforme" sousTitre="Un point par plateforme (couleur = UMR)">
                    <Nuage points={points} couleurs={couleurUnite} titreX="Nombre d'utilisateurs (enquête)" titreY="Total ETP personnel" onPoint={(p) => ctx.basculer("p.plateforme", p.libelle)} />
                </Panneau>
                <Panneau titre="Utilisateurs" exportable={false}>
                    <TableDonnees lignes={tableUtilisateurs} hauteur={300} colonnes={[
                        { cle: "labo", libelle: "Laboratoire", valeur: (l) => l.labo },
                        { cle: "type", libelle: "Type d'utilisateur", valeur: (l) => l.type },
                        { cle: "n", libelle: "Répondants", valeur: (l) => l.n, numerique: true, format: (v) => formatNombre(v) },
                    ]} />
                </Panneau>
                <Panneau titre="Personnel" exportable={false}>
                    <TableDonnees lignes={tablePersonnel} hauteur={300} colonnes={[
                        { cle: "unite", libelle: "UMR", valeur: (l) => l.unite },
                        { cle: "statut", libelle: "Statut", valeur: (l) => l.statut },
                        { cle: "corps", libelle: "Corps", valeur: (l) => l.corps },
                        { cle: "bap", libelle: "BAP", valeur: (l) => l.bap },
                        { cle: "n", libelle: "Personnes", valeur: (l) => l.n, numerique: true, format: (v) => formatNombre(v) },
                    ]} />
                </Panneau>
            </Grille>
        </>
    );
}
