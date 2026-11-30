<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Wiki;

/**
 * Scripts de changement de DNS, écrits pour un résolveur donné.
 *
 * Les commandes portent les adresses du résolveur choisi : un membre copie,
 * colle, et n'a rien à substituer — c'est précisément la substitution
 * manuelle qui produit les fautes de frappe et les configurations à moitié
 * appliquées.
 *
 * Chaque script est accompagné de sa commande de retour en arrière : proposer
 * une modification réseau sans dire comment la défaire n'est pas une aide.
 */
final class DnsScriptBuilder
{
    /**
     * Scripts pour un résolveur, un par système.
     *
     * @param array<string, mixed> $provider Entrée de DnsCatalog.
     * @return list<array{id: string, label: string, language: string, intro: string, code: string, revert: string}>
     */
    public static function forProvider(array $provider): array
    {
        /** @var list<string> $v4 */
        $v4 = $provider['ipv4'];
        /** @var list<string> $v6 */
        $v6 = $provider['ipv6'];
        $nom = (string) $provider['name'];
        $hote = (string) $provider['hostname'];

        return [
            [
                'id' => 'windows',
                'label' => 'Windows 10 / 11',
                'language' => 'powershell',
                'intro' => 'PowerShell ouvert en administrateur. Applique le résolveur à '
                    . 'toutes les cartes réseau actives, filaires et Wi-Fi.',
                'code' => self::windows($v4, $v6, $nom),
                'revert' => 'Get-NetAdapter | Where-Object Status -eq "Up" |'
                    . " Set-DnsClientServerAddress -ResetServerAddresses",
            ],
            [
                'id' => 'linux-systemd',
                'label' => 'Linux — systemd-resolved',
                'language' => 'bash',
                'intro' => 'La configuration par défaut sur Ubuntu, Fedora, Debian récent '
                    . 'et Arch. Vérifiable ensuite avec « resolvectl status ».',
                'code' => self::systemdResolved($v4, $v6, $hote, $nom),
                'revert' => 'sudo rm /etc/systemd/resolved.conf.d/99-veldra.conf'
                    . ' && sudo systemctl restart systemd-resolved',
            ],
            [
                'id' => 'linux-nm',
                'label' => 'Linux — NetworkManager',
                'language' => 'bash',
                'intro' => 'Pour une machine gérée par NetworkManager sans '
                    . 'systemd-resolved. S’applique à la connexion active.',
                'code' => self::networkManager($v4, $v6, $nom),
                'revert' => 'nmcli connection modify "$(nmcli -t -f NAME connection show --active'
                    . ' | head -1)" ipv4.ignore-auto-dns no ipv4.dns ""',
            ],
            [
                'id' => 'macos',
                'label' => 'macOS',
                'language' => 'bash',
                'intro' => 'Applique le résolveur au Wi-Fi. Remplacer « Wi-Fi » par '
                    . '« Ethernet » pour une connexion filaire.',
                'code' => self::macos($v4, $v6, $nom),
                'revert' => 'sudo networksetup -setdnsservers "Wi-Fi" empty',
            ],
            [
                'id' => 'mobile',
                'label' => 'Android et iOS',
                'language' => 'text',
                'intro' => 'Les mobiles ne prennent pas de script : ils se configurent '
                    . 'dans les réglages, et chiffrent la requête au passage.',
                'code' => self::mobile($hote, $nom),
                'revert' => 'Android : DNS privé → Désactivé. iOS : supprimer le profil installé.',
            ],
        ];
    }

    /**
     * @param list<string> $v4
     * @param list<string> $v6
     */
    private static function windows(array $v4, array $v6, string $nom): string
    {
        // IPv4 et IPv6 dans un seul appel : le cmdlet n'a pas de paramètre de
        // famille d'adresses, il prend la liste complète et remplace tout.
        $adresses = '"' . implode('","', [...$v4, ...$v6]) . '"';

        return <<<PS
            # {$nom} sur toutes les cartes réseau actives.
            # PowerShell doit être lancé en tant qu'administrateur.

            Get-NetAdapter | Where-Object { \$_.Status -eq 'Up' } | ForEach-Object {
                Set-DnsClientServerAddress -InterfaceIndex \$_.ifIndex -ServerAddresses {$adresses}
            }

            # Vide le cache pour que les anciennes réponses ne traînent pas.
            Clear-DnsClientCache

            Get-DnsClientServerAddress -AddressFamily IPv4 | Format-Table -AutoSize
            PS;
    }

    /**
     * @param list<string> $v4
     * @param list<string> $v6
     */
    private static function systemdResolved(array $v4, array $v6, string $hote, string $nom): string
    {
        $dns = implode(' ', [...$v4, ...$v6]);

        return <<<BASH
            # {$nom} via systemd-resolved, avec DNS-over-TLS.
            # Un fichier dédié plutôt qu'une édition de resolved.conf :
            # la mise à jour du système ne l'écrasera pas.

            sudo mkdir -p /etc/systemd/resolved.conf.d

            sudo tee /etc/systemd/resolved.conf.d/99-veldra.conf > /dev/null <<'EOF'
            [Resolve]
            DNS={$dns}
            DNSOverTLS=yes
            Domains=~.
            EOF

            sudo systemctl restart systemd-resolved
            resolvectl status | grep -A2 'DNS Servers'

            # Vérification : la réponse doit venir de {$hote}
            resolvectl query {$hote}
            BASH;
    }

    /**
     * @param list<string> $v4
     * @param list<string> $v6
     */
    private static function networkManager(array $v4, array $v6, string $nom): string
    {
        $ipv4 = implode(',', $v4);
        $ipv6 = implode(',', $v6);

        return <<<BASH
            # {$nom} sur la connexion active, via NetworkManager.

            CONNEXION="\$(nmcli -t -f NAME connection show --active | head -1)"

            nmcli connection modify "\$CONNEXION" \\
                ipv4.dns "{$ipv4}" \\
                ipv4.ignore-auto-dns yes \\
                ipv6.dns "{$ipv6}" \\
                ipv6.ignore-auto-dns yes

            # La connexion doit être relancée pour que le changement prenne.
            nmcli connection down "\$CONNEXION" && nmcli connection up "\$CONNEXION"

            nmcli device show | grep IP4.DNS
            BASH;
    }

    /**
     * @param list<string> $v4
     * @param list<string> $v6
     */
    private static function macos(array $v4, array $v6, string $nom): string
    {
        $tous = implode(' ', [...$v4, ...$v6]);

        return <<<BASH
            # {$nom} sur le Wi-Fi.
            # « networksetup -listallnetworkservices » liste les interfaces.

            sudo networksetup -setdnsservers "Wi-Fi" {$tous}

            # Vide le cache et relance le résolveur du système.
            sudo dscacheutil -flushcache
            sudo killall -HUP mDNSResponder

            networksetup -getdnsservers "Wi-Fi"
            BASH;
    }

    private static function mobile(string $hote, string $nom): string
    {
        return <<<TEXT
            Android 9 et suivants — DNS privé (chiffré, valable en Wi-Fi et en 4G/5G)
              Réglages → Réseau et Internet → DNS privé
              Choisir « Nom d'hôte du fournisseur DNS privé »
              Saisir : {$hote}

            iOS et iPadOS
              Aucun réglage natif par nom d'hôte. Installer le profil de configuration
              fourni par {$nom} depuis son site officiel, puis :
              Réglages → Général → VPN et gestion de l'appareil → activer le profil.

              Pour un réseau Wi-Fi précis uniquement :
              Réglages → Wi-Fi → (i) du réseau → Configurer le DNS → Manuel
            TEXT;
    }
}
