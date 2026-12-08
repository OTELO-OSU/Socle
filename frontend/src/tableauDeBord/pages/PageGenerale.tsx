import { useMemo } from "react";
import { Carte, Panneau, TableDonnees } from "../composants/Panneaux";
import { Secteurs } from "../composants/Graphiques";
import { vueParts } from "../composants/vues";
import { Grille, Rangee } from "../composants/Grille";
import { agreger, formatEuros, formatNombre, libelleInstance, LIBELLES_UTILISATION, somme, type Contexte } from "../modele";
import { echelleCouleurs } from "../palette";
import type { TdbPlateforme } from "../types";

export default function PageGenerale({ ctx }: { ctx: Contexte }) {
    const { donnees, plateformes, idsPlateformes } = ctx;

    const couleurUnite = ctx.couleurUnite;
    const equipements = useMemo(() => donnees.equipements.filter((e) => idsPlateformes.has(e.plateformeId)), [donnees, idsPlateformes]);
    const personnels = useMemo(() => donnees.personnels.filter((p) => idsPlateformes.has(p.plateformeId)), [donnees, idsPlateformes]);

    const parUnite = useMemo(() => {
        const m = agreger(plateformes, (p) => [p.unite]);
        return [...m.entries()].sort((a, b) => b[1] - a[1]).map(([libelle, valeur]) => ({ libelle, valeur, couleur: couleurUnite(libelle) }));
    }, [plateformes, couleurUnite]);

    const utilisation = useMemo(() => {
        const cles = Object.keys(LIBELLES_UTILISATION) as (keyof TdbPlateforme["utilisation"])[];
        const couleurs = echelleCouleurs(cles.map((c) => LIBELLES_UTILISATION[c]));
        return cles.map((c) => ({ libelle: LIBELLES_UTILISATION[c], valeur: somme(plateformes, (p) => p.utilisation[c]), couleur: couleurs(LIBELLES_UTILISATION[c]) }));
    }, [plateformes]);
    const avecMoissonnees = ctx.donnees.plateformes.some((p) => p.instance !== null);
    const nbRenseignees = plateformes.filter((p) => Object.values(p.utilisation).some((v) => v !== null)).length;

    const lignesTable = useMemo(() => plateformes.map((p) => {
        const eq = equipements.filter((e) => e.plateformeId === p.id);
        const pers = personnels.filter((r) => r.plateformeId === p.id);
        return {
            instance: libelleInstance(p),
            unite: p.unite,
            nom: p.nom,
            reseau: p.reseaux.join(", ") || null,
            labellisation: p.labellisations.map((l) => l.nom).join(", ") || null,
            equipements: somme(eq, (e) => e.nombre),
            cout: somme(eq, (e) => e.cout),
            etp: somme(pers, (r) => r.etp),
        };
    }).sort((a, b) => a.unite.localeCompare(b.unite, "fr") || a.nom.localeCompare(b.nom, "fr")), [plateformes, equipements, personnels]);

    return (
        <>
            <Rangee>
                <Carte valeur={formatNombre(plateformes.length)} libelle="Plateformes" />
                <Carte valeur={formatNombre(somme(equipements, (e) => e.nombre))} libelle="Équipements" />
                <Carte valeur={formatEuros(somme(equipements, (e) => e.cout))} libelle="Coût total d'achat" />
                <Carte valeur={formatNombre(new Set(personnels.map((p) => p.personne)).size)} libelle="Personnes" />
                <Carte valeur={formatNombre(somme(personnels, (p) => p.etp), 1)} libelle="ETP / an" />
            </Rangee>
            <Grille colonnes={2}>
                <Panneau titre="Plateformes par UMR / UAR" sousTitre="Cliquez sur une part pour filtrer" vueTableau={vueParts(parUnite, "UMR / UAR", "Plateformes")}>
                    <Secteurs parts={parUnite} selection={ctx.filtres["p.unite"]} onSelection={(v) => ctx.basculer("p.unite", v)} />
                </Panneau>
                <Panneau titre="Taux d'utilisation des plateformes" sousTitre={`Répartition cumulée des taux déclarés (${nbRenseignees} plateforme${nbRenseignees > 1 ? "s" : ""} renseignée${nbRenseignees > 1 ? "s" : ""})`}
                    vueTableau={vueParts(utilisation, "Usage", "Somme des taux (%)")}>
                    <Secteurs parts={utilisation} format={(v) => `${formatNombre(v)} pts`} />
                </Panneau>
            </Grille>
            <Panneau titre="Plateformes" sousTitre="Équipements, coût et ETP de l'année sélectionnée" exportable={false}>
                    <TableDonnees hauteur={260} lignes={lignesTable} colonnes={[
                        ...(avecMoissonnees ? [{ cle: "instance", libelle: "Instance", valeur: (l: (typeof lignesTable)[number]) => l.instance }] : []),
                        { cle: "unite", libelle: "UMR / UAR", valeur: (l) => l.unite },
                        { cle: "nom", libelle: "Plateforme", valeur: (l) => l.nom },
                        { cle: "equipements", libelle: "Équip.", valeur: (l) => l.equipements, numerique: true },
                        { cle: "cout", libelle: "Coût", valeur: (l) => l.cout, numerique: true, format: formatEuros },
                        { cle: "etp", libelle: "ETP", valeur: (l) => l.etp, numerique: true, format: (v) => formatNombre(v, 1) },
                        { cle: "reseau", libelle: "Réseau", valeur: (l) => l.reseau },
                        { cle: "labellisation", libelle: "Labellisation", valeur: (l) => l.labellisation },
                    ]} />
                </Panneau>
        </>
    );
}
