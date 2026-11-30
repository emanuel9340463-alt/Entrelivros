(() => {
  const openButton = document.querySelector("[data-open-access-qr]");
  const dialog = document.getElementById("accessQrDialog");
  const closeButton = dialog?.querySelector("[data-close-access-qr]");
  const qrContainer = document.getElementById("accessQrCode");
  const qrError = document.getElementById("accessQrError");
  const qrLink = document.getElementById("accessQrLink");
  const localhostWarning = document.getElementById("accessQrLocalhostWarning");

  if (
    !openButton ||
    !dialog ||
    !closeButton ||
    !qrContainer ||
    !qrError ||
    !qrLink ||
    !localhostWarning
  ) {
    return;
  }

  let loginUrl = null;
  const baseUrlConfigurada = dialog.dataset.appBaseUrl.trim();

  try {
    const baseUrl = baseUrlConfigurada
      ? new URL(baseUrlConfigurada)
      : new URL(".", window.location.href);

    if (
      !["http:", "https:"].includes(baseUrl.protocol) ||
      !baseUrl.hostname ||
      baseUrl.username ||
      baseUrl.password ||
      baseUrl.search ||
      baseUrl.hash
    ) {
      throw new Error("APP_BASE_URL precisa ser um endereço HTTP(S) válido.");
    }

    if (!baseUrl.pathname.endsWith("/")) {
      baseUrl.pathname += "/";
    }

    loginUrl = new URL("login.php", baseUrl);
    qrLink.href = loginUrl.href;
    qrLink.textContent = loginUrl.href;
    localhostWarning.hidden = ![
      "localhost",
      "127.0.0.1",
      "[::1]",
    ].includes(loginUrl.hostname);
  } catch (error) {
    console.error("Endereço público inválido para o código QR.", error);
    qrLink.removeAttribute("href");
    qrLink.textContent = "Endereço de acesso indisponível.";
    localhostWarning.hidden = true;
    qrError.textContent =
      "Não foi possível determinar o endereço público. Confira a configuração APP_BASE_URL.";
    qrError.hidden = false;
  }

  openButton.addEventListener("click", () => {
    qrContainer.replaceChildren();
    if (!loginUrl) {
      qrError.hidden = false;
      dialog.showModal();
      return;
    }
    qrError.hidden = true;

    const Writer = window.ZXingBrowser?.BrowserQRCodeSvgWriter;
    if (!Writer) {
      qrError.textContent =
        "Não foi possível carregar o gerador do código QR. Recarregue a página e tente novamente.";
      qrError.hidden = false;
    } else {
      try {
        new Writer().writeToDom(qrContainer, loginUrl.href, 272, 272);
        const svg = qrContainer.querySelector("svg");
        svg.setAttribute("role", "img");
        svg.setAttribute("aria-label", "Código QR para abrir a tela de login");
      } catch (error) {
        console.error("Não foi possível gerar o código QR.", error);
        qrError.textContent =
          "Não foi possível gerar o código QR para este endereço.";
        qrError.hidden = false;
      }
    }

    dialog.showModal();
  });

  closeButton.addEventListener("click", () => dialog.close());
})();
