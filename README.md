# IPSGo2RTC – go2rtc-Modul für IP-Symcon

Bindet [go2rtc](https://github.com/AlexxIT/go2rtc) als alternatives Stream-Backend in die
Kachel-Visualisierung von IP-Symcon 8.x ein. Ziel ist der direkte Vergleich von
Ladezeit und Zuverlässigkeit gegen die native Symcon-Stream-Kachel (Medien-Objekt):
Die Kamera liefert RTSP/H.264 an go2rtc, der Browser holt sich den Stream per
WebRTC/MSE/HLS über ein iframe auf `stream.html` von go2rtc.

## Inhalt der Library

| Datei | Zweck |
|---|---|
| `library.json` | Library "IPSGo2RTC" |
| `Go2RTCStream/module.json` | Device-Instanz "Go2RTCStream" (Prefix `GO2RTC`) |
| `Go2RTCStream/module.php` | Modullogik (API-Registrierung, Kachel, HTMLBox) |
| `Go2RTCStream/form.json` | Konfigurationsformular inkl. Buttons |
| `Go2RTCStream/locale.json` | Deutsche Übersetzung |

---

## 1. go2rtc unter Windows einrichten

### Download & Entpacken

1. Von <https://github.com/AlexxIT/go2rtc/releases/latest> die Datei **`go2rtc_win64.zip`** laden.
2. Nach **`C:\go2rtc`** entpacken (Ergebnis: `C:\go2rtc\go2rtc_win64.exe`).

### Minimale `go2rtc.yaml`

Datei `C:\go2rtc\go2rtc.yaml` anlegen (RTSP-URL an die eigene Kamera anpassen):

```yaml
streams:
  kamera1: rtsp://benutzer:passwort@192.168.1.50:554/stream1

api:
  listen: ":1984"

webrtc:
  listen: ":8555"
```

Zum Testen `go2rtc_win64.exe` per Doppelklick starten und im Browser
<http://127.0.0.1:1984> öffnen – der Stream `kamera1` muss dort unter "links"
abspielbar sein (z. B. `stream.html`).

> **Hinweis:** Streams, die über die API (bzw. den AutoRegister-Haken des Moduls)
> angelegt werden, sind je nach go2rtc-Version nach einem go2rtc-Neustart wieder weg.
> Für den Dauerbetrieb den Stream zusätzlich fest in `go2rtc.yaml` eintragen –
> das Modul registriert bei aktivem AutoRegister ohnehin bei jedem "Übernehmen"
> und bei jedem Symcon-Start erneut.

### Autostart über die Windows-Aufgabenplanung

Entweder als Admin-Eingabeaufforderung:

```bat
schtasks /Create /TN "go2rtc" /TR "\"C:\go2rtc\go2rtc_win64.exe\" -config \"C:\go2rtc\go2rtc.yaml\"" /SC ONSTART /RU SYSTEM /RL HIGHEST
```

Oder per GUI (Aufgabenplanung → "Aufgabe erstellen…"):

- **Allgemein:** Name `go2rtc`, "Unabhängig von der Benutzeranmeldung ausführen", Konto `SYSTEM`, "Mit höchsten Privilegien ausführen"
- **Trigger:** "Beim Start"
- **Aktion:** Programm `C:\go2rtc\go2rtc_win64.exe`, Argumente `-config C:\go2rtc\go2rtc.yaml`
- **Einstellungen:** "Aufgabe beenden, falls sie länger ausgeführt wird als" **deaktivieren**

### Firewall-Freigaben

Als Admin-Eingabeaufforderung (nötig, sobald andere Geräte im LAN zugreifen):

```bat
netsh advfirewall firewall add rule name="go2rtc API" dir=in action=allow protocol=TCP localport=1984
netsh advfirewall firewall add rule name="go2rtc WebRTC TCP" dir=in action=allow protocol=TCP localport=8555
netsh advfirewall firewall add rule name="go2rtc WebRTC UDP" dir=in action=allow protocol=UDP localport=8555
```

---

## 2. Modul in Symcon installieren

### Variante A: Module Control (Git, empfohlen)

1. Dieses Repository auf einen Git-Server pushen (z. B. GitHub, siehe unten).
2. Symcon-Konsole → **Kern Instanzen → Module Control → Hinzufügen** → Repo-URL
   eintragen (z. B. `https://github.com/marom300/IPSGo2RTC.git`).

### Variante B: Manuell kopieren

Den kompletten Ordner `IPSGo2RTC` (mit `library.json` im Root) nach
`C:\ProgramData\Symcon\modules\IPSGo2RTC` kopieren und den Symcon-Dienst neu starten
(oder in Module Control "Aktualisieren").

### Instanz anlegen

Objektbaum → **+ → Instanz** → "Go2RTCStream" (Suchbegriff "go2rtc") auswählen.

---

## 3. Instanz konfigurieren

| Property | Bedeutung | Default |
|---|---|---|
| **Host** | go2rtc-API aus Sicht des Symcon-Servers | `127.0.0.1` |
| **API-Port** | go2rtc-API/Web-UI-Port | `1984` |
| **Client-Host** | IP, unter der der **Browser** go2rtc erreicht (LAN-IP des Rechners, z. B. `192.168.1.10`). Leer = Host übernehmen. **Nicht 127.0.0.1**, sonst funktioniert die Kachel nur direkt am Server. | leer |
| **Streamname** | Name des Streams in go2rtc (z. B. `kamera1`) | leer |
| **Quell-URL (RTSP)** | RTSP-URL der Kamera | leer |
| **Wiedergabemodus** | `webrtc,mse` (empfohlen), `webrtc`, `mse` oder `hls` | `webrtc,mse` |
| **AutoRegister** | Registriert den Stream bei jedem "Übernehmen" und bei Symcon-Start per `PUT /api/streams` in go2rtc | aus |

**Buttons im Formular:**

- **Stream registrieren** – legt den Stream per API in go2rtc an (`PUT /api/streams?name=…&src=…`).
- **Status prüfen** – fragt `GET /api/streams` ab, listet alle registrierten Streams
  und zeigt die Kachel-URL an. Fehler landen zusätzlich im Meldungsfenster.

**Instanzstatus:** `Stream aktiv` (102), `Kein Streamname konfiguriert` (104),
`go2rtc-API-Fehler` (200, Details im Meldungsfenster).

### In die Visualisierung einbinden

- **Kachel-Visualisierung:** Die Instanz im Objektbaum sichtbar schalten und in der
  Kachel-Visualisierung platzieren – die Kachel rendert den go2rtc-Player als iframe.
- **Altes WebFront:** Die automatisch angelegte Variable **"Stream (WebFront)"**
  (~HTMLBox) einbinden – gleicher iframe, festes 16:9-Format.

---

## 4. Wichtig: Mixed Content (HTTP vs. HTTPS)

Die Kachel lädt ein **http://**-iframe. Eine über **HTTPS** geöffnete Visualisierung
(insbesondere **Symcon Connect** `https://…ipmagic.de`) blockiert dieses iframe als
"Mixed Content" – die Kachel bleibt dann leer.

**Für den Test deshalb die Visualisierung lokal über `http://<symcon-ip>:3777`
öffnen** (bzw. den lokalen HTTP-Port der Visualisierung). Für einen späteren
Produktivbetrieb über Connect bräuchte go2rtc ein eigenes HTTPS-Zertifikat oder
einen Reverse-Proxy – für den hier geplanten Vergleichstest nicht nötig.

---

## 5. Vergleichs-Testplan: go2rtc vs. native Stream-Kachel

**Aufbau:** Dieselbe Kamera zweimal auf dasselbe Dashboard legen:

1. **Nativ:** Medien-Objekt (Stream) mit der RTSP-URL anlegen und als Kachel platzieren.
2. **go2rtc:** Go2RTCStream-Instanz (gleiche Kamera) daneben platzieren.

### Messung "Zeit bis zum ersten Bild"

1. Chrome → Dashboard öffnen → **F12 → Netzwerk-Tab**, "Cache deaktivieren" anhaken.
2. Seite neu laden (F5) und Stoppuhr/Netzwerk-Wasserfall nutzen: Zeit vom Reload bis
   zum ersten sichtbaren Videobild je Kachel notieren. Im Wasserfall sieht man bei
   go2rtc den Abruf von `stream.html` und den anschließenden WebSocket-/WebRTC-Aufbau.
3. **Mindestens 5 Durchläufe**, Median vergleichen (erste Messung verwerfen, Cache-Effekte).

### Zuverlässigkeit / Reconnect

Je Szenario prüfen, ob und wie schnell das Bild von selbst wiederkommt:

- Browser-Tab 1–2 Minuten in den Hintergrund, dann zurückwechseln
- Gerät (Tablet/Handy) in Standby schicken, nach 5 Minuten aufwecken
- Browser-Refresh (F5) mehrfach hintereinander
- Kamera kurz vom Netz trennen (WLAN/PoE) und wieder verbinden

### Mehrere gleichzeitige Viewer

Dashboard parallel auf 3+ Geräten öffnen. Interessant, weil viele Kameras nur
2–4 gleichzeitige RTSP-Clients erlauben: Nativ öffnet u. U. jeder Viewer eine eigene
RTSP-Verbindung zur Kamera, go2rtc hält **eine** Kameraverbindung und verteilt an
beliebig viele Browser.

### Ergebnisprotokoll (Vorschlag)

| Kriterium | Nativ | go2rtc |
|---|---|---|
| Zeit bis 1. Bild (Median, 5 Läufe) | | |
| Latenz (Uhr vor Kamera) | | |
| Reconnect nach Tab-Wechsel | | |
| Reconnect nach Standby | | |
| 3 Viewer gleichzeitig stabil? | | |

---

## 6. Troubleshooting

- **Kachel schwarz/leer:** `http://<ClientHost>:1984/stream.html?src=<name>` direkt im
  Browser des Client-Geräts öffnen. Geht das nicht → Firewall (Port 1984) oder
  falscher Client-Host. Geht es direkt, aber nicht in der Kachel → Mixed Content (Punkt 4).
- **WebRTC verbindet nicht (Bild kommt erst nach Sekunden per MSE):** UDP 8555
  blockiert → Firewall-Regeln prüfen; Modus `webrtc,mse` lässt MSE als Fallback zu.
- **H.265/HEVC-Kameras:** MSE/WebRTC im Browser meist nur mit H.264 zuverlässig –
  Kamera auf H.264 stellen (laut Anforderung hier ohnehin H.264).
- **"go2rtc-API nicht erreichbar":** Läuft `go2rtc_win64.exe`? Task in der
  Aufgabenplanung gestartet? Port 1984 belegt?
