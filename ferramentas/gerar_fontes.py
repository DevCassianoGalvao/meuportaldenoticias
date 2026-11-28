"""
Gera as fontes dos cards (painel/assets/fontes/cards/*.woff) a partir de arquivos OFL.
Fixa o peso/largura das fontes variáveis e corta para caracteres latinos (português).
Uso (só no desenvolvimento, nunca na hospedagem):  python3 ferramentas/gerar_fontes.py PASTA_DAS_FONTES_ORIGINAIS
Requer: fontTools.
"""
import sys, os
from fontTools.ttLib import TTFont
from fontTools.varLib import instancer
from fontTools import subset

ORIGEM = sys.argv[1] if len(sys.argv) > 1 else "/usr/share/fonts"
DESTINO = os.path.join(os.path.dirname(__file__), "..", "painel", "assets", "fontes", "cards")
UNICODES = "U+0000-00FF,U+0131,U+0152-0153,U+02C6,U+02DA,U+02DC,U+2000-206F,U+20AC,U+2122,U+2212"

# arquivo de saída: (arquivo de origem relativo a ORIGEM, eixos para fixar)
FONTES = {
    "anton-400":               ("truetype/google-fonts/ofl/anton/Anton-Regular.ttf", None),
    "archivo-black-400":       ("truetype/google-fonts/ofl/archivoblack/ArchivoBlack-Regular.ttf", None),
    "poppins-700":             ("truetype/google-fonts/Poppins-Bold.ttf", None),
    "montserrat-800":          ("truetype/google-fonts/ofl/montserrat/Montserrat[wght].ttf", {"wght": 800}),
    "roboto-condensed-700":    ("truetype/google-fonts/ofl/roboto/Roboto[wdth,wght].ttf", {"wght": 700, "wdth": 75}),
    "open-sans-condensed-800": ("truetype/google-fonts/ofl/opensans/OpenSans[wdth,wght].ttf", {"wght": 800, "wdth": 75}),
    "fira-sans-900":           ("truetype/google-fonts/ofl/firasans/FiraSans-Black.ttf", None),
    "inter-900":               ("opentype/inter/Inter-Black.otf", None),
    "bitter-800":              ("truetype/google-fonts/ofl/bitter/Bitter[wght].ttf", {"wght": 800}),
    "lora-700":                ("truetype/google-fonts/Lora-Variable.ttf", {"wght": 700}),
    # apoio (editoria, rodapé, chamada)
    "source-sans-400":         ("truetype/google-fonts/ofl/sourcesans3/SourceSans3[wght].ttf", {"wght": 400}),
    "source-sans-700":         ("truetype/google-fonts/ofl/sourcesans3/SourceSans3[wght].ttf", {"wght": 700}),
    "inter-400":               ("opentype/inter/Inter-Regular.otf", None),
    "inter-700":               ("opentype/inter/Inter-Bold.otf", None),
    "roboto-400":              ("truetype/google-fonts/ofl/roboto/Roboto[wdth,wght].ttf", {"wght": 400, "wdth": 100}),
    "roboto-700":              ("truetype/google-fonts/ofl/roboto/Roboto[wdth,wght].ttf", {"wght": 700, "wdth": 100}),
    "open-sans-400":           ("truetype/google-fonts/ofl/opensans/OpenSans[wdth,wght].ttf", {"wght": 400, "wdth": 100}),
    "open-sans-700":           ("truetype/google-fonts/ofl/opensans/OpenSans[wdth,wght].ttf", {"wght": 700, "wdth": 100}),
    "fira-sans-400":           ("truetype/google-fonts/ofl/firasans/FiraSans-Regular.ttf", None),
    "fira-sans-700":           ("truetype/google-fonts/ofl/firasans/FiraSans-Bold.ttf", None),
}

os.makedirs(DESTINO, exist_ok=True)
for nome, (arq, eixos) in FONTES.items():
    fonte = TTFont(os.path.join(ORIGEM, arq))
    if eixos:
        fonte = instancer.instantiateVariableFont(fonte, eixos)
    op = subset.Options()
    op.flavor = "woff"
    op.layout_features = ["kern", "liga", "calt", "ccmp", "locl", "mark", "mkmk", "tnum", "lnum"]
    op.name_IDs = ["*"]
    op.notdef_outline = True
    s = subset.Subsetter(op)
    s.populate(unicodes=subset.parse_unicodes(UNICODES))
    s.subset(fonte)
    saida = os.path.join(DESTINO, nome + ".woff")
    subset.save_font(fonte, saida, op)
    print(f"{nome:26s} {os.path.getsize(saida)//1024:4d} KB")
