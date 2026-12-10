<?php
/**
 * Gera um .vbs de duplo clique (sem PowerShell) para criar atalho do Insight.
 */
require __DIR__ . '/../app/bootstrap.php';
require_login();

$url = trim((string) ($_GET['url'] ?? ''));
if ($url === '' || !preg_match('#^https?://#i', $url)) {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $base = rtrim(str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'] ?? ''))), '/');
    $url = $scheme . '://' . $host . $base . '/';
}
$url = rtrim($url, '/') . '/';

// Escape para string VBScript (aspas duplas)
$vbsUrl = str_replace('"', '""', $url);
$iconPath = 'C:\\xampp\\htdocs\\Reltorios\\assets\\icons\\insight.ico';
$iconPath2 = 'C:\\xampp\\htdocs\\Relatorios\\assets\\icons\\insight.ico';

$vbs = <<<VBS
' Insight — instalador simples (duplo clique)
Option Explicit
Dim sh, fso, desktop, startDir, browser, icon, url, lnkDesktop, lnkStart, sc, shellApp, folder, item, verb, pinned

url = "{$vbsUrl}"
Set sh = CreateObject("WScript.Shell")
Set fso = CreateObject("Scripting.FileSystemObject")

Function FindBrowser()
  Dim c, paths, i
  paths = Array( _
    sh.ExpandEnvironmentStrings("%ProgramFiles%\\Microsoft\\Edge\\Application\\msedge.exe"), _
    sh.ExpandEnvironmentStrings("%ProgramFiles(x86)%\\Microsoft\\Edge\\Application\\msedge.exe"), _
    sh.ExpandEnvironmentStrings("%ProgramFiles%\\Google\\Chrome\\Application\\chrome.exe"), _
    sh.ExpandEnvironmentStrings("%ProgramFiles(x86)%\\Google\\Chrome\\Application\\chrome.exe"), _
    sh.ExpandEnvironmentStrings("%LocalAppData%\\Google\\Chrome\\Application\\chrome.exe") _
  )
  For i = 0 To UBound(paths)
    If fso.FileExists(paths(i)) Then
      FindBrowser = paths(i)
      Exit Function
    End If
  Next
  FindBrowser = ""
End Function

browser = FindBrowser()
If browser = "" Then
  MsgBox "Microsoft Edge ou Google Chrome nao encontrado." & vbCrLf & "Instale o Edge e tente de novo.", vbCritical, "Insight"
  WScript.Quit 1
End If

icon = browser
If fso.FileExists("{$iconPath}") Then
  icon = "{$iconPath}"
ElseIf fso.FileExists("{$iconPath2}") Then
  icon = "{$iconPath2}"
End If

desktop = sh.SpecialFolders("Desktop")
lnkDesktop = desktop & "\\Insight.lnk"
Set sc = sh.CreateShortcut(lnkDesktop)
sc.TargetPath = browser
sc.Arguments = "--app=""" & url & """ --start-maximized"
sc.WindowStyle = 1
sc.Description = "Insight - Gestao de Indicadores"
sc.IconLocation = icon & ",0"
sc.Save

startDir = sh.SpecialFolders("Programs") & "\\Insight"
If Not fso.FolderExists(startDir) Then fso.CreateFolder startDir
lnkStart = startDir & "\\Insight.lnk"
Set sc = sh.CreateShortcut(lnkStart)
sc.TargetPath = browser
sc.Arguments = "--app=""" & url & """ --start-maximized"
sc.WindowStyle = 1
sc.Description = "Insight - Gestao de Indicadores"
sc.IconLocation = icon & ",0"
sc.Save

pinned = False
On Error Resume Next
Set shellApp = CreateObject("Shell.Application")
Set folder = shellApp.Namespace(desktop)
Set item = folder.ParseName("Insight.lnk")
If Not item Is Nothing Then
  For Each verb In item.Verbs
    If InStr(LCase(verb.Name), "barra de tarefas") > 0 Or InStr(LCase(verb.Name), "taskbar") > 0 Then
      verb.DoIt
      pinned = True
      Exit For
    End If
  Next
End If
On Error GoTo 0

sh.Run """" & browser & """ --app=""" & url & """ --start-maximized", 1, False

If pinned Then
  MsgBox "Insight instalado!" & vbCrLf & vbCrLf & _
    "- Atalho na Area de Trabalho" & vbCrLf & _
    "- Menu Iniciar" & vbCrLf & _
    "- Fixado na barra de tarefas", vbInformation, "Insight"
Else
  MsgBox "Insight instalado!" & vbCrLf & vbCrLf & _
    "- Atalho na Area de Trabalho" & vbCrLf & _
    "- Menu Iniciar" & vbCrLf & vbCrLf & _
    "Para fixar na barra: abra o Insight, clique com o botao direito no icone da barra e escolha Fixar na barra de tarefas.", vbInformation, "Insight"
End If
VBS;

header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="Instalar-Insight.vbs"');
header('Cache-Control: no-store');
echo $vbs;
