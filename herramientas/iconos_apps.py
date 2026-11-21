"""1.9.16: íconos de las apps (Android, iPhone, Windows y Mac) a partir de UN solo archivo.

Archivo de origen: marca/icono.png (PNG cuadrado, ideal 1024 × 1024, logo centrado; fondo transparente o de color).
Si no existe, se usa servidor/icons/icon-1024.png. Color de fondo: marca/icono-fondo.txt (ej. #16202b); si no existe,
el color de las esquinas del logo cuando es opaco, o #16202b.

Uso:
  python3 herramientas/iconos_apps.py movil                      # Android e iPhone (después de «npx cap add»)
  python3 herramientas/iconos_apps.py --escritorio escritorio/build/icon.png   # Windows y Mac

Qué genera:
  Android  res/mipmap-*/ic_launcher.png, ic_launcher_round.png (cuadrado y redondo) y ic_launcher_foreground.png
           (ícono adaptable de Android 8+: el logo dentro de la zona segura de 66 dp para que ningún teléfono lo recorte)
           y res/values/ic_launcher_background.xml con el color de fondo (antes quedaba blanco).
  iPhone   AppIcon.appiconset/AppIcon-512@2x.png de 1024 × 1024 SIN transparencia (Apple rechaza íconos con transparencia
           o de otro tamaño; antes se copiaba uno de 512 px).
  Windows / Mac  build/icon.png de 1024 × 1024 (electron-builder genera .ico y .icns).
"""
import os
import sys

from PIL import Image, ImageDraw

R = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))


def origen():
    if os.environ.get("RCC_ICONO"):  # otro archivo de origen (lo usa la prueba)
        return os.environ["RCC_ICONO"]
    for p in (os.path.join(R, "marca", "icono.png"), os.path.join(R, "servidor", "icons", "icon-1024.png")):
        if os.path.isfile(p):
            return p
    sys.exit("No encontré marca/icono.png ni servidor/icons/icon-1024.png")


def color_fondo(im):
    f = os.environ.get("RCC_ICONO_FONDO") or os.path.join(R, "marca", "icono-fondo.txt")
    if os.path.isfile(f):
        t = open(f, encoding="utf-8").read().strip().lstrip("#")
        if len(t) == 6:
            return tuple(int(t[i:i + 2], 16) for i in (0, 2, 4))
    px = [im.getpixel(p) for p in ((0, 0), (im.width - 1, 0), (0, im.height - 1), (im.width - 1, im.height - 1))]
    if all(p[3] > 250 for p in px) and len({p[:3] for p in px}) == 1:
        return px[0][:3]
    return (0x16, 0x20, 0x2B)


def contenido(im, fondo):
    """Recorta al dibujo del logo (sin márgenes transparentes ni del color de fondo)."""
    a = im.split()[3]
    caja = a.point(lambda v: 255 if v > 8 else 0).getbbox()
    if caja and caja != (0, 0, im.width, im.height):
        return im.crop(caja)
    # logo opaco: recorta lo que es igual al fondo
    dif = Image.new("RGBA", im.size, fondo + (255,))
    from PIL import ImageChops
    caja = ImageChops.difference(im.convert("RGB"), dif.convert("RGB")).convert("L").point(lambda v: 255 if v > 24 else 0).getbbox()
    return im.crop(caja) if caja else im


def lienzo(lado, logo, fondo, fraccion, transparente=False, forma=None):
    """Logo centrado; fraccion = lado máximo del logo respecto del lienzo."""
    base = Image.new("RGBA", (lado, lado), (0, 0, 0, 0) if transparente else fondo + (255,))
    k = fraccion * lado / max(logo.width, logo.height)
    lg = logo.resize((max(1, round(logo.width * k)), max(1, round(logo.height * k))), Image.LANCZOS)
    base.alpha_composite(lg, ((lado - lg.width) // 2, (lado - lg.height) // 2))
    if forma:
        m = Image.new("L", (lado, lado), 0)
        d = ImageDraw.Draw(m)
        if forma == "redondo":
            d.ellipse((0, 0, lado - 1, lado - 1), fill=255)
        else:
            d.rounded_rectangle((0, 0, lado - 1, lado - 1), radius=round(lado * 0.22), fill=255)
        base.putalpha(Image.composite(base.split()[3], Image.new("L", (lado, lado), 0), m))
    return base


def android(movil, logo, fondo):
    res = os.path.join(movil, "android", "app", "src", "main", "res")
    if not os.path.isdir(res):
        return print("Android: no hay proyecto (corra antes «npx cap add android»).")
    dens = {"mdpi": 1, "hdpi": 1.5, "xhdpi": 2, "xxhdpi": 3, "xxxhdpi": 4}
    for d, f in dens.items():
        carpeta = os.path.join(res, "mipmap-" + d)
        os.makedirs(carpeta, exist_ok=True)
        lado = round(48 * f)
        lienzo(lado, logo, fondo, 0.70, forma="cuadrado").save(os.path.join(carpeta, "ic_launcher.png"))
        lienzo(lado, logo, fondo, 0.62, forma="redondo").save(os.path.join(carpeta, "ic_launcher_round.png"))
        # adaptable: 108 dp; zona segura 66 dp de diámetro → el logo (por su diagonal) cabe en ~61 dp
        lf = round(108 * f)
        frac = 61 / 108 / ((1 + (min(logo.width, logo.height) / max(logo.width, logo.height)) ** 2) ** 0.5)
        lienzo(lf, logo, fondo, frac, transparente=True).save(os.path.join(carpeta, "ic_launcher_foreground.png"))
    vals = os.path.join(res, "values")
    os.makedirs(vals, exist_ok=True)
    with open(os.path.join(vals, "ic_launcher_background.xml"), "w", encoding="utf-8") as fh:
        fh.write('<?xml version="1.0" encoding="utf-8"?>\n<resources>\n    <color name="ic_launcher_background">#%02X%02X%02X</color>\n</resources>\n' % fondo)
    print("Android: íconos listos en 5 densidades (cuadrado, redondo y adaptable con fondo #%02X%02X%02X)." % fondo)


def iphone(movil, logo, fondo):
    s = os.path.join(movil, "ios", "App", "App", "Assets.xcassets", "AppIcon.appiconset")
    if not os.path.isdir(s):
        return print("iPhone: no hay proyecto (corra antes «npx cap add ios»).")
    lienzo(1024, logo, fondo, 0.72).convert("RGB").save(os.path.join(s, "AppIcon-512@2x.png"))
    print("iPhone: ícono de 1024 × 1024 sin transparencia listo.")


def escritorio(destino, logo, fondo):
    os.makedirs(os.path.dirname(os.path.abspath(destino)), exist_ok=True)
    lienzo(1024, logo, fondo, 0.66, forma="cuadrado").save(destino)
    print("Windows y Mac: " + destino + " (1024 × 1024) listo.")


def main():
    src = origen()
    im = Image.open(src).convert("RGBA")
    if im.width < 512 or im.height < 512:
        print("Aviso: " + src + " mide " + str(im.size) + "; use al menos 1024 × 1024 para que se vea nítido.")
    fondo = color_fondo(im)
    logo = contenido(im, fondo)
    print("Origen: " + (os.path.relpath(src, R) if src.startswith(R) else src) + " · fondo #%02X%02X%02X" % fondo)
    a = sys.argv[1:]
    if "--escritorio" in a:
        i = a.index("--escritorio")
        escritorio(a[i + 1], logo, fondo)
        del a[i:i + 2]
    for movil in a:
        android(movil, logo, fondo)
        iphone(movil, logo, fondo)


if __name__ == "__main__":
    main()
