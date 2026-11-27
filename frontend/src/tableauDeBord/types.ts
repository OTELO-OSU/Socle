export type Utilisation = {
    equipeOperante: number | null;
    collaborationInterne: number | null;
    collaborationExterne: number | null;
    prestation: number | null;
};

export type ClasseNommee = { type: string; nom: string };

export type TdbPlateforme = {
    id: number;
    nom: string;
    nomLong: string | null;
    annee: number | null;
    brouillon: boolean;
    unite: string;
    uniteId: number | null;
    ville: string | null;
    instrumentNational: boolean;
    remplissage: number | null;
    tags: string[];
    reseaux: string[];
    observatoires: ClasseNommee[];
    labellisations: ClasseNommee[];
    utilisation: Utilisation;
};

export type TdbEquipement = {
    id: number;
    plateformeId: number;
    nom: string | null;
    marque: string | null;
    modele: string | null;
    annee: number | null;
    nombre: number;
    cout: number | null;
    financeurs: string[];
    modeAcces: string | null;
    critique: boolean | null;
    origine: string | null;
    cper: boolean | null;
};

export type TdbPersonnel = {
    personne: number;
    plateformeId: number;
    etp: number | null;
    statut: string | null;
    corps: string | null;
    bap: string | null;
    emploiType: string | null;
    employeur: string | null;
    unite: string | null;
    genre: 'F' | 'H' | null;
    age: number | null;
};

export type TdbEnquete = {
    enquete: string;
    reponse: string;
    laboratoire: string | null;
    equipe: string | null;
    profil: string | null;
    statut: string | null;
    observatoire: string | null;
    plateformeId: number | null;
    plateforme: string | null;
    typeUtilisateur: string | null;
    commentaire: string | null;
};

export type TdbImportInfo = {
    date: string;
    fichier: string | null;
    lignesImportees: number;
    lignesIgnorees: number;
    erreurs: { ligne: number; message: string }[];
};

export type TdbDonnees = {
    meta: {
        annee: number | null;
        annees: number[];
        donneesRhSensibles: boolean;
        imports: Record<string, TdbImportInfo>;
        genereLe: string;
    };
    plateformes: TdbPlateforme[];
    equipements: TdbEquipement[];
    personnels: TdbPersonnel[];
    enquetes: TdbEnquete[];
};

export type TypeImport = 'plateformes' | 'personnels' | 'equipements' | 'enquetes';

export type RapportImport = {
    type: TypeImport;
    simulation: boolean;
    lignesImportees: number;
    lignesIgnorees: number;
    erreurs: { ligne: number; message: string }[];
};
