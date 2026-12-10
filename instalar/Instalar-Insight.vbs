' Insight — instalador simples (duplo clique)
' URL padrao do XAMPP. Para outra URL, use a pagina instalar.php
Option Explicit
Dim sh, fso, desktop, startDir, browser, icon, url, lnkDesktop, lnkStart, sc, shellApp, folder, item, verb, pinned

url = "http://localhost:8080/Reltorios/"
Set sh = CreateObject("WScript.Shell")
Set fso = CreateObject("Scripting.FileSystemObject")

Function FindBrowser()
  Dim paths, i
  paths = Array( _
    sh.ExpandEnvironmentStrings("%ProgramFiles%\Microsoft\Edge\Application\msedge.exe"), _
    sh.ExpandEnvironmentStrings("%ProgramFiles(x86)%\Microsoft\Edge\Application\msedge.exe"), _
    sh.ExpandEnvironmentStrings("%ProgramFiles%\Google\Chrome\Application\chrome.exe"), _
    sh.ExpandEnvironmentStrings("%ProgramFiles(x86)%\Google\Chrome\Application\chrome.exe"), _
    sh.ExpandEnvironmentStrings("%LocalAppData%\Google\Chrome\Application\chrome.exe") _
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
  MsgBox "Microsoft Edge ou Google Chrome nao encontrado.", vbCritical, "Insight"
  WScript.Quit 1
End If

icon = browser
If fso.FileExists("C:\xampp\htdocs\Reltorios\assets\icons\insight.ico") Then
  icon = "C:\xampp\htdocs\Reltorios\assets\icons\insight.ico"
End If

desktop = sh.SpecialFolders("Desktop")
lnkDesktop = desktop & "\Insight.lnk"
Set sc = sh.CreateShortcut(lnkDesktop)
sc.TargetPath = browser
sc.Arguments = "--app=""" & url & """ --start-maximized"
sc.WindowStyle = 1
sc.Description = "Insight - Gestao de Indicadores"
sc.IconLocation = icon & ",0"
sc.Save

startDir = sh.SpecialFolders("Programs") & "\Insight"
If Not fso.FolderExists(startDir) Then fso.CreateFolder startDir
lnkStart = startDir & "\Insight.lnk"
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
  MsgBox "Insight instalado!" & vbCrLf & "- Area de Trabalho" & vbCrLf & "- Menu Iniciar" & vbCrLf & "- Barra de tarefas", vbInformation, "Insight"
Else
  MsgBox "Insight instalado!" & vbCrLf & "- Area de Trabalho" & vbCrLf & "- Menu Iniciar" & vbCrLf & vbCrLf & "Para fixar: botao direito no icone da barra > Fixar na barra de tarefas.", vbInformation, "Insight"
End If
