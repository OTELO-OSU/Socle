import { symfony } from "../utils/axios";

export type Unite = {
    id: number;
    nom: string;
    acronyme: string;
    codeUnite: string;
};

export type Corps = {
    id: number;
    nom: string;
    acronyme: string | null;
    grades: Grade[] | null;
    compatible_bap: boolean;
    compatible_cnu: boolean;
    compatible_section: boolean;
}

export type Grade = {
    id: number;
    nom: string;
}

export type Ville = {
    id: number;
    nom: string;
    numero_departement: number;
    departement: string;
}

export type Employeur = {
    id: number;
    nom: string;
    acronyme: string | null;
    epic: boolean;
}

export type Bap = {
    id: number;
    lettre: string;
    nom: string;
    emploiTypes: EmploiType[] | null;
}

export type EmploiType = {
    id: number;
    nom: string;
    acronyme: string | null;
}

export type Cnu = {
    id: number;
    numero: number;
    nom: string;
}

export type SectionCnrs = {
    id: number;
    numero: number;
    nom: string;
}

export type TypeContrat = {
    id: number;
    nom: string;
}

export type TreeNode = {
    id: number;
    label: string;
    children?: TreeNode[];
};

export type SourceFinancement = {
    id: number;
    nom: string;
    acronyme: string | null;
}

export type Operation = {
    id: number;
    nom: string;
    description: string | null;
}

export type TypeContratMaintenance = {
    id: number;
    nom: string;
}

export type MethodeDeterminationTarif = {
    id: number;
    nom: string;
}

export type Universite = {
    id: number;
    nom: string;
    acronyme: string | null;
}

export type ModaliteRecrutement = {
    id: number;
    nom: string;
}

export type OptionInstrument = {
    value: string;
    label: string;
};

export async function fetchAccessibilitesInstrument() {
    const { data } = await symfony.get<OptionInstrument[]>("/dictionnaire/accessibilites_instrument");
    return data;
}

export async function fetchOperateursInstrument() {
    const { data } = await symfony.get<OptionInstrument[]>("/dictionnaire/operateurs_instrument");
    return data;
}

export async function fetchUnites() {
    const { data } = await symfony.get<Unite[]>("/dictionnaire/unites");

    return data;
}

export async function fetchCorps() {
    const { data } = await symfony.get<Corps[]>("/dictionnaire/corps");

    return data;
}

export async function fetchVilles() {
    const { data } = await symfony.get<Ville[]>("/dictionnaire/villes");

    return data;
}

export async function fetchEmployeurs() {
    const { data } = await symfony.get<Employeur[]>("/dictionnaire/employeurs");

    return data;
}

export async function fetchModalitesRecrutement() {
    const { data } = await symfony.get<ModaliteRecrutement[]>("/dictionnaire/modalites_recrutement");

    return data;
}

export async function fetchBaps() {
    const { data } = await symfony.get<Bap[]>("/dictionnaire/baps");

    return data;
}

export async function fetchCnus() {
    const { data } = await symfony.get<Cnu[]>("/dictionnaire/cnus");

    return data;
}

export async function fetchSectionCnrs() {
    const { data } = await symfony.get<SectionCnrs[]>("/dictionnaire/sections_cnrs");

    return data;
}

export async function fetchTypeContrats() {
    const { data } = await symfony.get<TypeContrat[]>("/dictionnaire/type_contrat");

    return data;
}

export async function fetchTreeViewFinancement() {
    const { data } = await symfony.get<TreeNode[]>("/dictionnaire/treeview_financement");

    return data;
}

export async function fetchSourcesFinancement() {
    const { data } = await symfony.get<SourceFinancement[]>("/dictionnaire/sources_financement");

    return data;
}

export async function fetchOperations() {
    const { data } = await symfony.get<Operation[]>("/dictionnaire/operations");

    return data;
}

export async function fetchTypesContratsMaintenance() {
    const { data } = await symfony.get<TypeContratMaintenance[]>("/dictionnaire/type_contrat_maintenance");

    return data;
}

export async function fetchDeterminationTarifPlateforme() {
    const { data } = await symfony.get<MethodeDeterminationTarif[]>("/dictionnaire/determination_tarif");

    return data;
}

export async function fetchUniversites() {
    const { data } = await symfony.get<Universite[]>("/dictionnaire/universites");

    return data;
}