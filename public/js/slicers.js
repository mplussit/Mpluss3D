/**
 * M+ 3D – slicerne læreren kan velge i 3MF-dialogen.
 *
 * En nettside kan ikke starte et program ut fra en filbane. Noen slicere har i
 * stedet registrert sin egen lenketype (f.eks. bambustudio://). Lenken inneholder
 * adressen til 3MF-filen, og sliceren henter den selv. Kontrollert i kildekoden
 * til slicerne i desember 2026:
 *   Bambu Studio  henter bare .3mf, og spør først om filen er til å stole på
 *   OrcaSlicer    henter fra alle adresser
 *   Cura          henter fra alle adresser (versjon 5.7 og nyere)
 *   PrusaSlicer   godtar bare printables.com og thingiverse.com
 *   Creality Print godtar bare koder fra sin egen nettside
 */

export const SLICERS = [
    { id: 'bambu', name: 'Bambu Studio', link: (url, mac) => (mac ? 'bambustudioopen://' : 'bambustudio://open?file=') + encodeURIComponent(url),
        note: 'Bambu Studio spør om du vil åpne en fil fra et ukjent nettsted. Svar ja.' },
    { id: 'orca', name: 'OrcaSlicer', link: (url) => 'orcaslicer://open?file=' + encodeURIComponent(url) },
    { id: 'cura', name: 'UltiMaker Cura', link: (url) => 'cura://open?file=' + encodeURIComponent(url),
        note: 'Krever Cura 5.7 eller nyere.' },
    { id: 'prusa', name: 'PrusaSlicer' },
    { id: 'creality', name: 'Creality Print' },
    { id: 'annen', name: 'En annen slicer' },
];

export const slicerById = (id) => SLICERS.find((s) => s.id === id) ?? null;

/** Lenken som starter sliceren med filen, eller null når den ikke kan startes fra nettleseren. */
export function slicerLink(id, fileUrl, platform = '') {
    return slicerById(id)?.link?.(fileUrl, /mac/i.test(platform)) ?? null;
}
