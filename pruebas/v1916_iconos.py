"""1.9.16: íconos de las apps desde un solo archivo (herramientas/iconos_apps.py).
Genera los íconos en una carpeta temporal con un logo de prueba y comprueba tamaños, transparencia, zona segura de Android y color de fondo.
Uso: python3 pruebas/v1916_iconos.py   (necesita Pillow: pip3 install pillow)"""
import math, os, subprocess, sys, tempfile
R = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
ok = n = 0
def T(m, c):
    global ok, n
    n += 1; ok += bool(c); print(("OK   " if c else "FALLA") + " " + m)
try:
    from PIL import Image, ImageDraw
except ImportError:
    print("ERROR falta Pillow para generar los íconos: instálelo con «pip3 install pillow»"); print("\n0/1"); sys.exit(1)
W = tempfile.mkdtemp(prefix="rcc-iconos-")
mov = os.path.join(W, "movil"); res = os.path.join(mov, "android", "app", "src", "main", "res"); ios = os.path.join(mov, "ios", "App", "App", "Assets.xcassets", "AppIcon.appiconset")
os.makedirs(os.path.join(res, "values")); os.makedirs(ios)
open(os.path.join(res, "values", "ic_launcher_background.xml"), "w").write('<resources><color name="ic_launcher_background">#FFFFFF</color></resources>')
# logo de prueba: cuadrado naranja que llega a los bordes, sobre fondo transparente con margen
lg = Image.new("RGBA", (1024, 1024), (0, 0, 0, 0)); ImageDraw.Draw(lg).rectangle((112, 112, 911, 911), fill=(224, 138, 0, 255)); lg.save(os.path.join(W, "logo.png"))
open(os.path.join(W, "fondo.txt"), "w").write("#0a3d62")
env = dict(os.environ, RCC_ICONO=os.path.join(W, "logo.png"), RCC_ICONO_FONDO=os.path.join(W, "fondo.txt"))
r = subprocess.run([sys.executable, os.path.join(R, "herramientas", "iconos_apps.py"), mov, "--escritorio", os.path.join(W, "esc", "icon.png")], env=env, capture_output=True, text=True)
T("el generador termina sin errores", r.returncode == 0 and "Android: íconos listos" in r.stdout and "iPhone" in r.stdout)
dens = {"mdpi": 1, "hdpi": 1.5, "xhdpi": 2, "xxhdpi": 3, "xxxhdpi": 4}
tam = all(Image.open(os.path.join(res, "mipmap-" + d, "ic_launcher.png")).size == (round(48 * f),) * 2 and Image.open(os.path.join(res, "mipmap-" + d, "ic_launcher_round.png")).size == (round(48 * f),) * 2 and Image.open(os.path.join(res, "mipmap-" + d, "ic_launcher_foreground.png")).size == (round(108 * f),) * 2 for d, f in dens.items())
T("Android: cuadrado, redondo y adaptable en las 5 densidades con su tamaño", tam)
fg = Image.open(os.path.join(res, "mipmap-xxxhdpi", "ic_launcher_foreground.png")).convert("RGBA"); s = fg.width; c = s / 2; rz = 33 / 108 * s
fuera = [(x, y) for y in range(0, s, 2) for x in range(0, s, 2) if fg.getpixel((x, y))[3] > 20 and math.hypot(x - c, y - c) > rz]
T("Android adaptable: el logo queda dentro de la zona segura de 66 dp (ningún teléfono lo recorta)", not fuera and fg.getpixel((int(c), int(c)))[3] > 200)
T("Android adaptable: fondo transparente en el frente", fg.getpixel((0, 0))[3] == 0)
T("Android: color de fondo del ícono adaptable = el elegido (antes blanco)", "#0A3D62" in open(os.path.join(res, "values", "ic_launcher_background.xml")).read())
rd = Image.open(os.path.join(res, "mipmap-xxxhdpi", "ic_launcher_round.png")).convert("RGBA")
T("Android redondo: esquinas transparentes y centro con el logo", rd.getpixel((0, 0))[3] == 0 and rd.getpixel((96, 96))[:3] == (224, 138, 0))
ic = Image.open(os.path.join(ios, "AppIcon-512@2x.png"))
T("iPhone: 1024 × 1024 sin transparencia (lo que exige Apple)", ic.size == (1024, 1024) and ic.mode == "RGB" and ic.getpixel((4, 4)) == (10, 61, 98))
es = Image.open(os.path.join(W, "esc", "icon.png"))
T("Windows y Mac: 1024 × 1024 con el logo al centro", es.size == (1024, 1024) and es.convert("RGBA").getpixel((512, 512))[:3] == (224, 138, 0))
# sin proyectos nativos: avisa y no falla
r2 = subprocess.run([sys.executable, os.path.join(R, "herramientas", "iconos_apps.py"), os.path.join(W, "vacio")], env=env, capture_output=True, text=True)
T("sin proyecto nativo avisa y no falla", r2.returncode == 0 and "no hay proyecto" in r2.stdout)
w = subprocess.run(["grep", "-c", "iconos_apps.py", os.path.join(R, ".github", "workflows", "instaladores.yml")], capture_output=True, text=True).stdout.strip()
T("la compilación en GitHub usa el generador en las 4 apps (" + w + ")", w == "4")
print("\n%d/%d" % (ok, n)); sys.exit(0 if ok == n else 1)
