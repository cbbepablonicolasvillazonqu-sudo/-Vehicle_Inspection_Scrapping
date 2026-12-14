/**
 * Tema oscuro del panel del personal (clase `tema-panel` en el <body> de
 * layouts/app). Las vistas del panel están escritas con utilidades claras
 * (bg-white, text-slate-800, bg-green-100…); en vez de reescribir cientos de
 * clases, este plugin las "traduce" a la paleta de The Underground Auto solo
 * dentro de `.tema-panel`. Va en addBase (siempre se emite, sin depender del
 * escaneo) y gana por especificidad: `.tema-panel .bg-white` pesa más que
 * `.bg-white`.
 *
 * Contraste: texto principal blanco y secundario plata sobre #0B0B0F/#16161D
 * (≥ 10:1); los matices de color (verde, rojo, naranja…) pasan a su tono 300
 * o 400 sobre un fondo del mismo color al 10-15 % (≥ 7:1).
 */
import plugin from 'tailwindcss/plugin';

const esc = (c) => c.replace(/([:/.\[\]])/g, '\\$1');

function rgba(hex, a) {
    const n = parseInt(hex.slice(1), 16);
    return `rgb(${(n >> 16) & 255} ${(n >> 8) & 255} ${n & 255} / ${a})`;
}

export default plugin(function ({ addBase, theme }) {
    const c = (ruta) => theme(`colors.${ruta}`);
    const NEGRO = c('marca.negro');
    const SUPERFICIE = c('marca.superficie');
    const BORDE = c('marca.borde');
    const PLATA = c('marca.plata');

    const reglas = {};
    // clase => declaración(es). El prefijo se agrega al emitir.
    const poner = (clase, decl, pseudo = '') => {
        reglas[`.tema-panel .${esc(clase)}${pseudo}`] = decl;
    };
    const fondo = (v) => ({ 'background-color': v });
    const texto = (v) => ({ color: v });
    const borde = (v) => ({ 'border-color': v });

    // ── Neutros (slate y gray se tratan igual) ──────────────────────────
    for (const g of ['slate', 'gray']) {
        // Fondos
        poner('bg-white', fondo(SUPERFICIE));
        poner('bg-white/80', fondo(rgba(NEGRO, 0.85)));
        poner('bg-white/90', fondo(rgba(NEGRO, 0.9)));
        poner('bg-white/95', fondo(rgba(NEGRO, 0.95)));
        poner(`bg-${g}-50`, fondo('rgb(255 255 255 / 0.03)'));
        poner(`bg-${g}-100`, fondo('rgb(255 255 255 / 0.06)'));
        poner(`bg-${g}-200`, fondo('rgb(255 255 255 / 0.1)'));
        poner(`hover:bg-${g}-50`, fondo('rgb(255 255 255 / 0.05)'), ':hover');
        poner(`hover:bg-${g}-100`, fondo('rgb(255 255 255 / 0.08)'), ':hover');
        poner(`hover:bg-white`, fondo('rgb(255 255 255 / 0.06)'), ':hover');
        poner(`focus:bg-${g}-100`, fondo('rgb(255 255 255 / 0.08)'), ':focus');
        poner(`active:bg-${g}-100`, fondo('rgb(255 255 255 / 0.08)'), ':active');
        poner(`disabled:bg-${g}-100`, fondo('rgb(255 255 255 / 0.04)'), ':disabled');

        // Texto
        for (const n of [900, 800, 700]) poner(`text-${g}-${n}`, texto('#FFFFFF'));
        for (const n of [600, 500]) poner(`text-${g}-${n}`, texto(PLATA));
        poner(`text-${g}-400`, texto(rgba(PLATA, 0.7)));
        poner(`hover:text-${g}-800`, texto('#FFFFFF'), ':hover');
        poner(`hover:text-${g}-900`, texto('#FFFFFF'), ':hover');
        poner(`hover:text-${g}-400`, texto(PLATA), ':hover');
        poner(`hover:text-${g}-500`, texto('#FFFFFF'), ':hover');
        poner(`disabled:text-${g}-500`, texto(rgba(PLATA, 0.6)), ':disabled');
        poner(`active:text-${g}-500`, texto(PLATA), ':active');
        poner(`active:text-${g}-700`, texto('#FFFFFF'), ':active');

        // Bordes, separadores y anillos
        for (const n of [100, 200, 300]) {
            poner(`border-${g}-${n}`, borde(BORDE));
            poner(`ring-${g}-${n}`, { '--tw-ring-color': BORDE });
            poner(`divide-${g}-${n}`, borde(BORDE), ' > :not([hidden]) ~ :not([hidden])');
        }
        poner(`hover:border-${g}-300`, borde(rgba(PLATA, 0.4)), ':hover');
        poner(`hover:ring-${g}-300`, { '--tw-ring-color': rgba(PLATA, 0.4) }, ':hover');
        poner(`ring-${g}-400`, { '--tw-ring-color': 'rgb(255 255 255 / 0.2)' });
    }
    // Anillo negro del menú desplegable: sobre fondo oscuro no se ve; usar borde plata tenue.
    poner('ring-black', { '--tw-ring-color': rgba(PLATA, 0.2) });

    // ── Familias de color (insignias, avisos, íconos) ───────────────────
    const familias = ['amber', 'orange', 'yellow', 'green', 'emerald', 'red', 'teal', 'purple', 'violet', 'pink'];
    for (const f of familias) {
        const base = c(`${f}.500`);
        const claro = f === 'green' || f === 'emerald' ? c(`${f}.400`) : c(`${f}.300`);
        poner(`bg-${f}-50`, fondo(rgba(base, 0.1)));
        poner(`bg-${f}-100`, fondo(rgba(base, 0.15)));
        poner(`hover:bg-${f}-50`, fondo(rgba(base, 0.12)), ':hover');
        poner(`hover:bg-${f}-100`, fondo(rgba(base, 0.2)), ':hover');
        for (const n of [600, 700, 800, 900]) poner(`text-${f}-${n}`, texto(claro));
        for (const n of [700, 800]) poner(`hover:text-${f}-${n}`, texto(c(`${f}.200`)), ':hover');
        for (const n of [200, 300]) {
            poner(`border-${f}-${n}`, borde(rgba(base, 0.4)));
            poner(`ring-${f}-${n}`, { '--tw-ring-color': rgba(base, 0.4) });
            poner(`hover:ring-${f}-${n}`, { '--tw-ring-color': rgba(base, 0.5) }, ':hover');
        }
    }

    addBase(reglas);
});
