; HP mekanik di Wi-Fi bengkel membuka server di laptop ini. Aturan untuk program (bukan hanya port) supaya Windows
; tidak menampilkan dialog firewall; kalau dialog itu ditolak, Windows membuat aturan blokir yang mengalahkan aturan izin.
; Data di C:\ProgramData\BengkelData sengaja TIDAK dihapus saat uninstall.
!macro NSIS_HOOK_POSTINSTALL
  ; Nama lama (sebelum ganti nama ke SIMOTO) ikut dihapus supaya tidak tertinggal aturan ganda.
  nsExec::Exec 'netsh advfirewall firewall delete rule name="KunciPas server"'
  nsExec::Exec 'netsh advfirewall firewall delete rule name="SIMOTO server"'
  nsExec::Exec 'netsh advfirewall firewall add rule name="SIMOTO server" dir=in action=allow program="$INSTDIR\apache\bin\httpd.exe" protocol=TCP localport=8090 remoteip=localsubnet profile=any'
!macroend

!macro NSIS_HOOK_POSTUNINSTALL
  nsExec::Exec 'netsh advfirewall firewall delete rule name="SIMOTO server"'
!macroend
