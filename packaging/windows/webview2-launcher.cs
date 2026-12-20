using System;
using System.Drawing;
using System.IO;
using System.Reflection;
using System.Runtime.InteropServices;
using System.Threading.Tasks;
using System.Windows.Forms;
using Microsoft.Web.WebView2.Core;
using Microsoft.Web.WebView2.WinForms;

[assembly: AssemblyTitle("KC_SMA")]
[assembly: AssemblyDescription("Application Windows KC_SMA sans navigateur Chrome")]
[assembly: AssemblyCompany("KC_SMA")]
[assembly: AssemblyProduct("KC_SMA")]
[assembly: AssemblyVersion("1.0.0.0")]
[assembly: AssemblyFileVersion("1.0.0.0")]

internal static class Program
{
    private const string ApplicationUrl = "https://ahdd.ahdd.net";
    private const string CoreAssemblyResource = "WebView2Support.Microsoft.Web.WebView2.Core.dll";
    private const string WinFormsAssemblyResource = "WebView2Support.Microsoft.Web.WebView2.WinForms.dll";

    [DllImport("kernel32.dll", CharSet = CharSet.Unicode, SetLastError = true)]
    private static extern bool SetDllDirectory(string path);

    [STAThread]
    private static void Main()
    {
        AppDomain.CurrentDomain.AssemblyResolve += ResolveWebView2Assembly;

        try
        {
            PrepareNativeLoader();
        }
        catch (Exception ex)
        {
            MessageBox.Show(
                "Impossible de preparer le composant WebView2 : " + ex.Message,
                "KC_SMA",
                MessageBoxButtons.OK,
                MessageBoxIcon.Error);
            return;
        }

        Application.EnableVisualStyles();
        Application.SetCompatibleTextRenderingDefault(false);
        Application.Run(new ApplicationForm());
    }

    private static Assembly ResolveWebView2Assembly(object sender, ResolveEventArgs args)
    {
        string assemblyName = new AssemblyName(args.Name).Name;
        string resourceName;
        if (string.Equals(assemblyName, "Microsoft.Web.WebView2.Core", StringComparison.Ordinal))
        {
            resourceName = CoreAssemblyResource;
        }
        else if (string.Equals(assemblyName, "Microsoft.Web.WebView2.WinForms", StringComparison.Ordinal))
        {
            resourceName = WinFormsAssemblyResource;
        }
        else
        {
            return null;
        }

        using (Stream resource = Assembly.GetExecutingAssembly().GetManifestResourceStream(resourceName))
        {
            if (resource == null)
            {
                throw new FileNotFoundException("Un composant WebView2 integre est absent : " + resourceName);
            }

            using (MemoryStream assemblyBytes = new MemoryStream())
            {
                resource.CopyTo(assemblyBytes);
                return Assembly.Load(assemblyBytes.ToArray());
            }
        }
    }

    private static void PrepareNativeLoader()
    {
        string architecture = IntPtr.Size == 8 ? "x64" : "x86";
        string resourceName = "WebView2Support.WebView2Loader." + architecture + ".dll";
        string localApplicationData = Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData);
        string loaderDirectory = Path.Combine(localApplicationData, "KC_SMA", "WebView2", architecture);
        string loaderPath = Path.Combine(loaderDirectory, "WebView2Loader.dll");

        using (Stream resource = Assembly.GetExecutingAssembly().GetManifestResourceStream(resourceName))
        {
            if (resource == null)
            {
                throw new FileNotFoundException("Le composant WebView2 integre est absent : " + resourceName);
            }

            using (MemoryStream loaderBytes = new MemoryStream())
            {
                resource.CopyTo(loaderBytes);
                byte[] embeddedLoader = loaderBytes.ToArray();
                if (!File.Exists(loaderPath) || !FilesMatch(loaderPath, embeddedLoader))
                {
                    Directory.CreateDirectory(loaderDirectory);
                    File.WriteAllBytes(loaderPath, embeddedLoader);
                }
            }
        }

        if (!SetDllDirectory(loaderDirectory))
        {
            throw new System.ComponentModel.Win32Exception(Marshal.GetLastWin32Error());
        }
    }

    private static bool FilesMatch(string path, byte[] expected)
    {
        byte[] existing = File.ReadAllBytes(path);
        if (existing.Length != expected.Length)
        {
            return false;
        }

        for (int i = 0; i < existing.Length; i++)
        {
            if (existing[i] != expected[i])
            {
                return false;
            }
        }

        return true;
    }

    private sealed class ApplicationForm : Form
    {
        private readonly WebView2 browser;

        internal ApplicationForm()
        {
            Text = "KC_SMA";
            StartPosition = FormStartPosition.CenterScreen;
            MinimumSize = new Size(900, 600);
            Size = new Size(1280, 800);
            Icon = Icon.ExtractAssociatedIcon(Application.ExecutablePath);

            browser = new WebView2();
            browser.Dock = DockStyle.Fill;
            Controls.Add(browser);
            Shown += InitializeBrowser;
        }

        private async void InitializeBrowser(object sender, EventArgs e)
        {
            Shown -= InitializeBrowser;
            try
            {
                string userDataDirectory = Path.Combine(
                    Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData),
                    "KC_SMA",
                    "WebView2",
                    "UserData");
                CoreWebView2Environment environment =
                    await CoreWebView2Environment.CreateAsync(null, userDataDirectory, null);
                await browser.EnsureCoreWebView2Async(environment);
                browser.CoreWebView2.NewWindowRequested += OpenNewWindowInApplication;
                browser.Source = new Uri(ApplicationUrl);
            }
            catch (Exception ex)
            {
                MessageBox.Show(
                    "KC_SMA ne peut pas demarrer. Verifiez que le runtime Microsoft Edge WebView2 est installe et que le site est accessible." +
                    Environment.NewLine + Environment.NewLine +
                    "Runtime WebView2 : https://developer.microsoft.com/microsoft-edge/webview2/" +
                    Environment.NewLine + Environment.NewLine + ex.Message,
                    "KC_SMA",
                    MessageBoxButtons.OK,
                    MessageBoxIcon.Error);
                Close();
            }
        }

        private void OpenNewWindowInApplication(
            object sender,
            CoreWebView2NewWindowRequestedEventArgs e)
        {
            e.Handled = true;
            Uri target;
            if (Uri.TryCreate(e.Uri, UriKind.Absolute, out target) &&
                (target.Scheme == Uri.UriSchemeHttps || target.Scheme == Uri.UriSchemeHttp))
            {
                browser.CoreWebView2.Navigate(target.AbsoluteUri);
            }
        }
    }
}
