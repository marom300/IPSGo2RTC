<?php

declare(strict_types=1);

class Go2RTCStream extends IPSModule
{
    private const STATUS_ERROR_API = 200;

    public function Create()
    {
        //Never delete this line!
        parent::Create();

        $this->RegisterPropertyString('Host', '127.0.0.1');
        $this->RegisterPropertyInteger('Port', 1984);
        $this->RegisterPropertyString('ClientHost', '');
        $this->RegisterPropertyString('StreamName', '');
        $this->RegisterPropertyString('SourceURL', '');
        $this->RegisterPropertyString('Mode', 'webrtc,mse');
        $this->RegisterPropertyBoolean('AutoRegister', false);

        $this->RegisterVariableString('HTMLBox', $this->Translate('Stream (WebFront)'), '~HTMLBox', 10);

        //1 = Kachel liefert eigenes HTML über GetVisualizationTile()
        $this->SetVisualizationType(1);

        $this->RegisterMessage(0, IPS_KERNELSTARTED);
    }

    public function ApplyChanges()
    {
        //Never delete this line!
        parent::ApplyChanges();

        //Beim Systemstart ist das Netzwerk evtl. noch nicht verfügbar.
        //IPS_KERNELSTARTED (siehe MessageSink) ruft ApplyChanges erneut auf.
        if (IPS_GetKernelRunlevel() !== KR_READY) {
            return;
        }

        if (trim($this->ReadPropertyString('StreamName')) === '') {
            $this->SetValue('HTMLBox', '');
            $this->SetStatus(IS_INACTIVE);
            return;
        }

        $this->SetValue('HTMLBox', $this->BuildIframe(false));
        $this->SetStatus(IS_ACTIVE);

        if ($this->ReadPropertyBoolean('AutoRegister')) {
            $this->RegisterStream();
        }
    }

    public function MessageSink($TimeStamp, $SenderID, $Message, $Data)
    {
        if ($Message === IPS_KERNELSTARTED) {
            $this->ApplyChanges();
        }
    }

    public function GetVisualizationTile()
    {
        if (trim($this->ReadPropertyString('StreamName')) === '') {
            return '<!DOCTYPE html><html><head><meta charset="utf-8"></head>'
                . '<body style="margin:0;height:100vh;display:flex;align-items:center;justify-content:center;font-family:sans-serif;color:#888;">'
                . htmlspecialchars($this->Translate('No stream configured'), ENT_QUOTES)
                . '</body></html>';
        }

        return '<!DOCTYPE html><html style="height:100%;"><head><meta charset="utf-8"></head>'
            . '<body style="margin:0;padding:0;height:100%;overflow:hidden;background:#000;">'
            . $this->BuildIframe(true)
            . '</body></html>';
    }

    public function RegisterStream(): string
    {
        $name = trim($this->ReadPropertyString('StreamName'));
        $source = trim($this->ReadPropertyString('SourceURL'));

        if ($name === '' || $source === '') {
            $message = $this->Translate('Stream name and source URL must be configured before registering');
            $this->LogMessage($message, KL_WARNING);
            return $message;
        }

        $error = '';
        $response = $this->HttpRequest(
            'PUT',
            $this->ApiUrl('/api/streams') . '?name=' . rawurlencode($name) . '&src=' . rawurlencode($source),
            $error
        );

        if ($response === null) {
            $this->SetStatus(self::STATUS_ERROR_API);
            $message = sprintf($this->Translate('Registering stream "%s" failed: %s'), $name, $error);
            $this->LogMessage($message, KL_ERROR);
            return $message;
        }

        $this->SetStatus(IS_ACTIVE);
        return sprintf($this->Translate('Stream "%s" registered successfully'), $name);
    }

    public function CheckStatus(): string
    {
        $error = '';
        $response = $this->HttpRequest('GET', $this->ApiUrl('/api/streams'), $error);

        if ($response === null) {
            $this->SetStatus(self::STATUS_ERROR_API);
            $message = sprintf($this->Translate('go2rtc API not reachable: %s'), $error);
            $this->LogMessage($message, KL_ERROR);
            return $message;
        }

        $streams = json_decode($response, true);
        if (!is_array($streams)) {
            return sprintf($this->Translate('Unexpected API response: %s'), substr($response, 0, 500));
        }

        $name = trim($this->ReadPropertyString('StreamName'));
        $lines = [sprintf($this->Translate('go2rtc reports %d stream(s):'), count($streams))];
        foreach (array_keys($streams) as $streamName) {
            $line = '- ' . $streamName;
            if ($streamName === $name) {
                $line .= ' ' . $this->Translate('(this instance)');
            }
            $lines[] = $line;
        }
        if ($name !== '' && !array_key_exists($name, $streams)) {
            $lines[] = sprintf($this->Translate('Warning: stream "%s" is not registered yet'), $name);
        }
        $lines[] = '';
        $lines[] = $this->Translate('Tile URL:') . ' ' . $this->StreamUrl();

        return implode("\n", $lines);
    }

    private function ApiUrl(string $path): string
    {
        return sprintf(
            'http://%s:%d%s',
            trim($this->ReadPropertyString('Host')),
            $this->ReadPropertyInteger('Port'),
            $path
        );
    }

    private function StreamUrl(): string
    {
        //Der iframe läuft im Browser des Clients, nicht auf dem Symcon-Server.
        //Deshalb ClientHost verwenden; 127.0.0.1 funktioniert nur am Server selbst.
        $host = trim($this->ReadPropertyString('ClientHost'));
        if ($host === '') {
            $host = trim($this->ReadPropertyString('Host'));
        }

        return sprintf(
            'http://%s:%d/stream.html?src=%s&mode=%s',
            $host,
            $this->ReadPropertyInteger('Port'),
            rawurlencode(trim($this->ReadPropertyString('StreamName'))),
            rawurlencode($this->ReadPropertyString('Mode'))
        );
    }

    private function BuildIframe(bool $fillParent): string
    {
        //Das alte WebFront gibt der HTMLBox keine nutzbare Höhe,
        //daher dort festes Seitenverhältnis statt height:100%.
        $style = $fillParent
            ? 'width:100%;height:100%;border:0;display:block;'
            : 'width:100%;aspect-ratio:16/9;border:0;display:block;';

        return sprintf(
            '<iframe src="%s" style="%s" allow="autoplay; fullscreen" allowfullscreen></iframe>',
            htmlspecialchars($this->StreamUrl(), ENT_QUOTES),
            $style
        );
    }

    private function HttpRequest(string $method, string $url, string &$error): ?string
    {
        $this->SendDebug('HttpRequest', $method . ' ' . $url, 0);

        $ch = curl_init($url);
        if ($ch === false) {
            $error = 'curl_init failed';
            return null;
        }

        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 10
        ]);

        $response = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            $error = $curlError !== '' ? $curlError : 'connection failed';
            return null;
        }

        if ($httpCode < 200 || $httpCode >= 300) {
            $error = sprintf('HTTP %d: %s', $httpCode, substr((string) $response, 0, 300));
            return null;
        }

        $this->SendDebug('HttpRequest', 'HTTP ' . $httpCode . ': ' . substr((string) $response, 0, 1024), 0);
        return (string) $response;
    }
}
