using System;
using System.Diagnostics;
using System.IO;
using System.Reflection;
using System.Windows.Forms;

[assembly: AssemblyTitle("KC_SMA")]
[assembly: AssemblyDescription("Lance KC_SMA dans une fenetre d'application Google Chrome")]
[assembly: AssemblyCompany("KC_SMA")]
[assembly: AssemblyProduct("KC_SMA")]
[assembly: AssemblyVersion("1.0.0.0")]
[assembly: AssemblyFileVersion("1.0.0.0")]

internal static class Program
{
    private const string ProfileDirectory = "Profile 2";
    private const string AppId = "echadlfleoodggelnbjmjkcoaapopijl";

    [STAThread]
    private static void Main()
    {
        string chromeProxyPath = FindChromeProxy();
        if (chromeProxyPath == null)
        {
            MessageBox.Show(
                "Google Chrome est introuvable. Installez Chrome pour ouvrir KC_SMA.",
                "KC_SMA",
                MessageBoxButtons.OK,
                MessageBoxIcon.Error);
            return;
        }

        string userDataDirectory = Path.Combine(
            Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData),
            "Google",
            "Chrome",
            "User Data");
        string profilePath = Path.Combine(userDataDirectory, ProfileDirectory);
        if (!Directory.Exists(profilePath))
        {
            MessageBox.Show(
                "Le profil Google Chrome \"" + ProfileDirectory + "\" est introuvable pour cet utilisateur. " +
                "Connectez-vous une premiere fois avec ce profil Chrome et installez l'application KC_SMA.",
                "KC_SMA",
                MessageBoxButtons.OK,
                MessageBoxIcon.Error);
            return;
        }

        ProcessStartInfo startInfo = new ProcessStartInfo();
        startInfo.FileName = chromeProxyPath;
        startInfo.Arguments = "--profile-directory=\"" + ProfileDirectory + "\" --app-id=" + AppId;
        startInfo.UseShellExecute = false;

        try
        {
            if (Process.Start(startInfo) == null)
            {
                throw new InvalidOperationException("Windows n'a pas demarre Google Chrome.");
            }
        }
        catch (Exception ex)
        {
            MessageBox.Show(
                "Impossible d'ouvrir l'application KC_SMA dans Chrome : " + ex.Message,
                "KC_SMA",
                MessageBoxButtons.OK,
                MessageBoxIcon.Error);
        }
    }

    private static string FindChromeProxy()
    {
        string[] candidates =
        {
            @"C:\Program Files\Google\Chrome\Application\chrome_proxy.exe",
            Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.ProgramFiles), "Google", "Chrome", "Application", "chrome_proxy.exe"),
            Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.ProgramFilesX86), "Google", "Chrome", "Application", "chrome_proxy.exe"),
            Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData), "Google", "Chrome", "Application", "chrome_proxy.exe")
        };

        foreach (string candidate in candidates)
        {
            if (!string.IsNullOrEmpty(candidate) && File.Exists(candidate))
            {
                return candidate;
            }
        }

        return null;
    }
}
