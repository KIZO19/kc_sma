using System;
using System.Diagnostics;
using System.Drawing;
using System.IO;
using System.Reflection;
using System.Windows.Forms;
using Microsoft.Win32;

[assembly: AssemblyTitle("KC_SMA Setup")]
[assembly: AssemblyDescription("Installation du lanceur Chrome KC_SMA")]
[assembly: AssemblyCompany("KC_SMA")]
[assembly: AssemblyProduct("KC_SMA")]
[assembly: AssemblyVersion("1.0.0.0")]
[assembly: AssemblyFileVersion("1.0.0.0")]

internal static class InstallerProgram
{
    private const string ProductName = "KC_SMA";
    private const string UninstallKey = @"Software\Microsoft\Windows\CurrentVersion\Uninstall\KC-SMA";
    private static readonly string[] ApplicationFiles =
    {
        "KC-SMA.exe",
        "kc.ico"
    };
    private static readonly string InstallDirectory = Path.Combine(
        Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData),
        "Programs",
        "KC-SMA");

    [STAThread]
    private static void Main(string[] args)
    {
        Application.EnableVisualStyles();
        Application.SetCompatibleTextRenderingDefault(false);

        if (Array.Exists(args, arg => string.Equals(arg, "/uninstall", StringComparison.OrdinalIgnoreCase)))
        {
            Uninstall();
            return;
        }

        using (InstallerForm form = new InstallerForm())
        {
            Application.Run(form);
            if (form.LaunchWhenFinished)
            {
                try
                {
                    Process.Start(Path.Combine(InstallDirectory, "KC-SMA.exe"));
                }
                catch (Exception ex)
                {
                    ShowError("KC-SMA a ete installe, mais n'a pas pu etre ouvert : " + ex.Message);
                }
            }
        }
    }

    private static void Install(bool createDesktopShortcut, InstallerForm form)
    {
        string launcherPath = Path.Combine(InstallDirectory, "KC-SMA.exe");
        string uninstallerPath = Path.Combine(InstallDirectory, "Uninstall.exe");
        string menuDirectory = Path.Combine(
            Environment.GetFolderPath(Environment.SpecialFolder.Programs),
            "KC_SMA");
        string previousMenuDirectory = Path.Combine(
            Environment.GetFolderPath(Environment.SpecialFolder.Programs),
            "Gestion scolaire");

        Directory.CreateDirectory(InstallDirectory);
        form.SetProgress(25, "Preparation des fichiers...");

        for (int i = 0; i < ApplicationFiles.Length; i++)
        {
            string fileName = ApplicationFiles[i];
            using (Stream resource = Assembly.GetExecutingAssembly().GetManifestResourceStream(fileName))
            {
                if (resource == null)
                {
                    throw new InvalidOperationException("Un fichier requis est absent du programme d'installation : " + fileName);
                }

                using (FileStream destination = new FileStream(
                    Path.Combine(InstallDirectory, fileName),
                    FileMode.Create,
                    FileAccess.Write))
                {
                    resource.CopyTo(destination);
                }
            }
        }

        File.Copy(Assembly.GetExecutingAssembly().Location, uninstallerPath, true);
        form.SetProgress(60, "Creation des raccourcis...");

        DeleteIfPresent(Path.Combine(previousMenuDirectory, "Gestion scolaire.lnk"));
        DeleteIfPresent(Path.Combine(previousMenuDirectory, "Desinstaller Gestion scolaire.lnk"));
        RemoveDirectoryIfEmpty(previousMenuDirectory);
        DeleteIfPresent(Path.Combine(
            Environment.GetFolderPath(Environment.SpecialFolder.DesktopDirectory),
            "Gestion scolaire.lnk"));

        Directory.CreateDirectory(menuDirectory);
        CreateShortcut(
            Path.Combine(menuDirectory, "KC_SMA.lnk"),
            launcherPath,
            "",
            "Ouvrir KC_SMA",
            Path.Combine(InstallDirectory, "kc.ico"));
        CreateShortcut(
            Path.Combine(menuDirectory, "Desinstaller KC_SMA.lnk"),
            uninstallerPath,
            "/uninstall",
            "Desinstaller KC_SMA",
            uninstallerPath);

        if (createDesktopShortcut)
        {
            CreateShortcut(
                Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.DesktopDirectory), "KC_SMA.lnk"),
                launcherPath,
                "",
                "Ouvrir KC_SMA",
                Path.Combine(InstallDirectory, "kc.ico"));
        }

        form.SetProgress(85, "Finalisation de l'installation...");
        using (RegistryKey key = Registry.CurrentUser.CreateSubKey(UninstallKey))
        {
            if (key == null)
            {
                throw new IOException("Impossible de creer les informations de desinstallation pour cet utilisateur.");
            }

            key.SetValue("DisplayName", ProductName);
            key.SetValue("DisplayVersion", "1.0.0");
            key.SetValue("Publisher", "KC_SMA");
            key.SetValue("InstallLocation", InstallDirectory);
            key.SetValue("DisplayIcon", Path.Combine(InstallDirectory, "kc.ico"));
            key.SetValue("UninstallString", "\"" + uninstallerPath + "\" /uninstall");
            key.SetValue("NoModify", 1, RegistryValueKind.DWord);
            key.SetValue("NoRepair", 1, RegistryValueKind.DWord);
        }

        form.SetProgress(100, "Installation terminee.");
    }

    private static void CreateShortcut(
        string shortcutPath,
        string targetPath,
        string arguments,
        string description,
        string iconPath)
    {
        Type shellType = Type.GetTypeFromProgID("WScript.Shell");
        if (shellType == null)
        {
            throw new InvalidOperationException("Le composant Windows requis pour creer des raccourcis est indisponible.");
        }

        object shell = null;
        object shortcut = null;
        try
        {
            shell = Activator.CreateInstance(shellType);
            shortcut = shellType.InvokeMember(
                "CreateShortcut",
                BindingFlags.InvokeMethod,
                null,
                shell,
                new object[] { shortcutPath });

            Type shortcutType = shortcut.GetType();
            shortcutType.InvokeMember("TargetPath", BindingFlags.SetProperty, null, shortcut, new object[] { targetPath });
            shortcutType.InvokeMember("Arguments", BindingFlags.SetProperty, null, shortcut, new object[] { arguments });
            shortcutType.InvokeMember(
                "WorkingDirectory",
                BindingFlags.SetProperty,
                null,
                shortcut,
                new object[] { Path.GetDirectoryName(targetPath) });
            shortcutType.InvokeMember("Description", BindingFlags.SetProperty, null, shortcut, new object[] { description });
            shortcutType.InvokeMember(
                "IconLocation",
                BindingFlags.SetProperty,
                null,
                shortcut,
                new object[] { iconPath + ",0" });
            shortcutType.InvokeMember("Save", BindingFlags.InvokeMethod, null, shortcut, null);
        }
        finally
        {
            if (shortcut != null && MarshalIsComObject(shortcut))
            {
                System.Runtime.InteropServices.Marshal.ReleaseComObject(shortcut);
            }

            if (shell != null && MarshalIsComObject(shell))
            {
                System.Runtime.InteropServices.Marshal.ReleaseComObject(shell);
            }
        }
    }

    private static bool MarshalIsComObject(object value)
    {
        return System.Runtime.InteropServices.Marshal.IsComObject(value);
    }

    private static void Uninstall()
    {
        string currentDirectory = Path.GetFullPath(Path.GetDirectoryName(Assembly.GetExecutingAssembly().Location));
        string expectedDirectory = Path.GetFullPath(InstallDirectory);
        if (!string.Equals(
            currentDirectory.TrimEnd(Path.DirectorySeparatorChar),
            expectedDirectory.TrimEnd(Path.DirectorySeparatorChar),
            StringComparison.OrdinalIgnoreCase))
        {
            ShowError("Le programme de desinstallation doit etre lance depuis le dossier d'installation de KC_SMA.");
            return;
        }

        DialogResult confirmation = MessageBox.Show(
            "Voulez-vous desinstaller KC_SMA de cet ordinateur ?",
            "Desinstallation de KC_SMA",
            MessageBoxButtons.YesNo,
            MessageBoxIcon.Question);
        if (confirmation != DialogResult.Yes)
        {
            return;
        }

        string menuDirectory = Path.Combine(
            Environment.GetFolderPath(Environment.SpecialFolder.Programs),
            "KC_SMA");
        string previousMenuDirectory = Path.Combine(
            Environment.GetFolderPath(Environment.SpecialFolder.Programs),
            "Gestion scolaire");
        string desktopShortcut = Path.Combine(
            Environment.GetFolderPath(Environment.SpecialFolder.DesktopDirectory),
            "KC_SMA.lnk");
        string previousDesktopShortcut = Path.Combine(
            Environment.GetFolderPath(Environment.SpecialFolder.DesktopDirectory),
            "Gestion scolaire.lnk");

        try
        {
            StartInstallDirectoryCleanup(currentDirectory);
            DeleteIfPresent(Path.Combine(menuDirectory, "KC_SMA.lnk"));
            DeleteIfPresent(Path.Combine(menuDirectory, "Desinstaller KC_SMA.lnk"));
            RemoveDirectoryIfEmpty(menuDirectory);
            DeleteIfPresent(Path.Combine(previousMenuDirectory, "Gestion scolaire.lnk"));
            DeleteIfPresent(Path.Combine(previousMenuDirectory, "Desinstaller Gestion scolaire.lnk"));
            RemoveDirectoryIfEmpty(previousMenuDirectory);
            DeleteIfPresent(desktopShortcut);
            DeleteIfPresent(previousDesktopShortcut);
            Registry.CurrentUser.DeleteSubKeyTree(UninstallKey, false);
        }
        catch (Exception ex)
        {
            ShowError("La desinstallation n'a pas pu se terminer : " + ex.Message);
        }
    }

    private static void StartInstallDirectoryCleanup(string installDirectory)
    {
        string escapedDirectory = installDirectory.Replace("'", "''");
        string script =
            "$ErrorActionPreference = 'Stop'; " +
            "try { Start-Sleep -Seconds 2; Remove-Item -LiteralPath '" + escapedDirectory + "' -Recurse -Force } " +
            "catch { Add-Type -AssemblyName System.Windows.Forms; " +
            "[void][System.Windows.Forms.MessageBox]::Show(" +
            "\"Impossible de supprimer les fichiers du programme : \" + $_.Exception.Message, " +
            "\"Desinstallation de KC_SMA\", " +
            "[System.Windows.Forms.MessageBoxButtons]::OK, " +
            "[System.Windows.Forms.MessageBoxIcon]::Error) }";
        string encodedScript = Convert.ToBase64String(System.Text.Encoding.Unicode.GetBytes(script));
        string powershellPath = Path.Combine(Environment.SystemDirectory, "WindowsPowerShell", "v1.0", "powershell.exe");
        if (!File.Exists(powershellPath))
        {
            throw new FileNotFoundException("PowerShell est requis pour terminer la desinstallation.", powershellPath);
        }

        ProcessStartInfo startInfo = new ProcessStartInfo();
        startInfo.FileName = powershellPath;
        startInfo.Arguments = "-NoProfile -WindowStyle Hidden -EncodedCommand " + encodedScript;
        startInfo.CreateNoWindow = true;
        startInfo.UseShellExecute = false;
        if (Process.Start(startInfo) == null)
        {
            throw new InvalidOperationException("Impossible de lancer le nettoyage des fichiers du programme.");
        }
    }

    private static void DeleteIfPresent(string path)
    {
        if (File.Exists(path))
        {
            File.Delete(path);
        }
    }

    private static void RemoveDirectoryIfEmpty(string path)
    {
        if (Directory.Exists(path) && Directory.GetFileSystemEntries(path).Length == 0)
        {
            Directory.Delete(path);
        }
    }

    private static void ShowError(string message)
    {
        MessageBox.Show(message, ProductName, MessageBoxButtons.OK, MessageBoxIcon.Error);
    }

    private sealed class InstallerForm : Form
    {
        private readonly CheckBox desktopShortcut;
        private readonly CheckBox launchAfterInstall;
        private readonly Button installButton;
        private readonly Button cancelButton;
        private readonly Label status;
        private readonly ProgressBar progress;
        private bool installed;

        internal bool LaunchWhenFinished
        {
            get { return installed && launchAfterInstall.Checked; }
        }

        internal InstallerForm()
        {
            Text = "Programme d'installation de KC_SMA";
            StartPosition = FormStartPosition.CenterScreen;
            FormBorderStyle = FormBorderStyle.FixedDialog;
            MaximizeBox = false;
            MinimizeBox = false;
            ClientSize = new Size(680, 455);
            Font = SystemFonts.MessageBoxFont;
            Icon = Icon.ExtractAssociatedIcon(Application.ExecutablePath);

            Panel header = new Panel();
            header.Dock = DockStyle.Top;
            header.Height = 88;
            header.BackColor = Color.FromArgb(35, 101, 69);
            Controls.Add(header);

            Label title = new Label();
            title.Text = "KC_SMA";
            title.ForeColor = Color.White;
            title.Font = new Font(Font.FontFamily, 19, FontStyle.Bold);
            title.Location = new Point(25, 16);
            title.AutoSize = true;
            header.Controls.Add(title);

            Label subtitle = new Label();
            subtitle.Text = "Installation de l'application KC_SMA";
            subtitle.ForeColor = Color.White;
            subtitle.Location = new Point(28, 54);
            subtitle.AutoSize = true;
            header.Controls.Add(subtitle);

            Label introduction = new Label();
            introduction.Text =
                "Ce programme installe un raccourci qui ouvre KC_SMA dans sa fenetre d'application Google Chrome. " +
                "Google Chrome doit contenir KC_SMA dans le profil « Profile 2 ».";
            introduction.Location = new Point(28, 116);
            introduction.Size = new Size(620, 48);
            Controls.Add(introduction);

            Label installPathLabel = new Label();
            installPathLabel.Text = "Dossier d'installation (profil Windows actuel) :";
            installPathLabel.Location = new Point(28, 190);
            installPathLabel.AutoSize = true;
            Controls.Add(installPathLabel);

            TextBox installPath = new TextBox();
            installPath.Location = new Point(28, 214);
            installPath.Size = new Size(620, 25);
            installPath.ReadOnly = true;
            installPath.Text = InstallDirectory;
            Controls.Add(installPath);

            desktopShortcut = new CheckBox();
            desktopShortcut.Text = "Creer un raccourci sur le Bureau";
            desktopShortcut.Location = new Point(28, 257);
            desktopShortcut.AutoSize = true;
            desktopShortcut.Checked = true;
            Controls.Add(desktopShortcut);

            launchAfterInstall = new CheckBox();
            launchAfterInstall.Text = "Ouvrir KC_SMA apres l'installation";
            launchAfterInstall.Location = new Point(28, 287);
            launchAfterInstall.AutoSize = true;
            launchAfterInstall.Checked = true;
            Controls.Add(launchAfterInstall);

            status = new Label();
            status.Text = "L'application et sa base de donnees doivent deja etre installees sur le serveur.";
            status.Location = new Point(28, 329);
            status.Size = new Size(620, 34);
            Controls.Add(status);

            progress = new ProgressBar();
            progress.Location = new Point(28, 371);
            progress.Size = new Size(620, 18);
            progress.Visible = false;
            Controls.Add(progress);

            Panel footer = new Panel();
            footer.Dock = DockStyle.Bottom;
            footer.Height = 58;
            footer.BorderStyle = BorderStyle.FixedSingle;
            Controls.Add(footer);

            installButton = new Button();
            installButton.Text = "Installer";
            installButton.Size = new Size(108, 30);
            installButton.Location = new Point(433, 13);
            installButton.Click += InstallButtonClick;
            footer.Controls.Add(installButton);

            cancelButton = new Button();
            cancelButton.Text = "Annuler";
            cancelButton.Size = new Size(108, 30);
            cancelButton.Location = new Point(551, 13);
            cancelButton.DialogResult = DialogResult.Cancel;
            footer.Controls.Add(cancelButton);

            AcceptButton = installButton;
            CancelButton = cancelButton;
        }

        internal void SetProgress(int value, string message)
        {
            progress.Visible = true;
            progress.Value = value;
            status.Text = message;
            Refresh();
        }

        private void InstallButtonClick(object sender, EventArgs e)
        {
            if (installed)
            {
                Close();
                return;
            }

            installButton.Enabled = false;
            cancelButton.Enabled = false;
            try
            {
                Install(desktopShortcut.Checked, this);
                installed = true;
                status.Text = "KC_SMA est installe et s'ouvrira dans son application Google Chrome.";
                desktopShortcut.Enabled = false;
                launchAfterInstall.Enabled = false;
                installButton.Text = "Terminer";
                installButton.Enabled = true;
                cancelButton.Visible = false;
                AcceptButton = installButton;
            }
            catch (Exception ex)
            {
                status.Text = "L'installation a echoue. Corrigez le probleme et reessayez.";
                ShowError("Impossible d'installer KC_SMA : " + ex.Message);
                installButton.Enabled = true;
                cancelButton.Enabled = true;
            }
        }
    }
}
