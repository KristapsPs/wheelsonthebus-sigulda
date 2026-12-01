# Izveido spraudņa CSS no prototipa stiliem: tikai moduļa noteikumi, mainīgie piesaistīti #sigulda-transport-app.
import os, re
HERE = os.path.dirname(os.path.abspath(__file__))
P = os.path.join(HERE, '..', 'sigulda-transports', 'assets')
parts = open(os.path.join(HERE, '_css_parts.txt'), encoding='utf-8').read()
root, rest = parts.split('\n@@MOD@@\n')
mod, rest = rest.split('\n@@TOAST@@\n')
toast, extra = rest.split('\n@@EXTRA@@\n')

root = root.replace(':root {', '#sigulda-transport-app {', 1)
out = []
for block in (mod, toast, extra):
    lines = [l for l in block.split('\n') if 'is-mobile-frame' not in l]
    out.append('\n'.join(lines))
css = '\n'.join(out)

def scope_leaflet(css):
    a = css.index('/* Leaflet 1.9.4 pamatstili')
    b = css.index('/* Pieturas uznirstošais logs */')
    seg = css[a:b]
    def fix(line):
        st = line.strip()
        if not st.startswith('.leaflet') or '{' not in st:
            return line
        res = []
        for rule in re.findall(r'[^{}]+\{[^{}]*\}', st):
            sel, body = rule.split('{', 1)
            sel = ','.join('#sigulda-transport-app ' + x.strip() for x in sel.split(','))
            res.append(sel + '{' + body)
        return '    ' + ''.join(res)
    seg = '\n'.join(fix(l) for l in seg.split('\n'))
    return css[:a] + seg + css[b:]
css = scope_leaflet(css)
css = css.replace('position: sticky;\n      top: 46px;', 'position: sticky;\n      top: var(--sig-tr-sticky-top, 8px);')
# Tēmas pogu/ievades lauku stilu neitralizēšana tikai moduļa iekšienē
reset = """
/* Aizsardzība pret WP tēmas globālajiem stiliem (tikai moduļa iekšienē) */
#sigulda-transport-app button { text-transform: none; letter-spacing: normal; line-height: 1.25; min-height: 0; box-shadow: none; }
#sigulda-transport-app select, #sigulda-transport-app input { margin: 0; max-width: 100%; }
#sigulda-transport-app table { margin: 0; }
#sigulda-transport-app h2, #sigulda-transport-app h3 { font-family: inherit; text-transform: none; letter-spacing: normal; }
#sigulda-transport-app .leaflet-container img { max-width: none !important; }
@media print {
  #sigulda-transport-app .sig-tr-filter-card, #sigulda-transport-app .sig-tr-sidebar, #sigulda-transport-app .sig-tr-mob-switch,
  #sigulda-transport-app #sig-tr-map-panel, #sigulda-transport-app .sig-tr-btn-outline, #sigulda-transport-app .sig-tr-toast { display: none !important; }
  #sigulda-transport-app .sig-tr-main-grid { display: block !important; }
  #sigulda-transport-app #sig-tr-timeline-block, #sigulda-transport-app #sig-tr-matrix-block { display: block !important; }
}
"""
head = "/*! Sigulda Transports - moduļa stili. Visi noteikumi attiecas tikai uz #sigulda-transport-app un .sig-tr-* klasēm. */\n"
open(os.path.join(P, 'sigulda-transports.css'), 'w', encoding='utf-8').write(head + root + '\n' + css + reset)
print('ok')
