import { createContext, useContext } from 'react';

/** Pilihan editor kartu dari server (App\Workflow\ComponentRules::options): isian baku, isian otomatis, jenis berkas. */
export interface CardOptions {
    standardFields: Record<string, string>; prefillSources: Record<string, string>;
    uploadTypes: string[]; maxUploadKb: number; catalogSources: Record<string, string>;
}

const empty: CardOptions = { standardFields: {}, prefillSources: {}, uploadTypes: [], maxUploadKb: 20480, catalogSources: {} };

export const CardOptionsContext = createContext<CardOptions>(empty);

export const useCardOptions = () => useContext(CardOptionsContext);
