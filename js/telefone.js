const campoTelefone = document.getElementById("telefone");

if (campoTelefone) {
  const formatarTelefone = () => {
    let digitos = campoTelefone.value.replace(/\D/g, "");
    if (digitos.startsWith("55") && digitos.length === 13) {
      digitos = digitos.slice(2);
    }
    digitos = digitos.slice(0, 11);

    const ddd = digitos.slice(0, 2);
    const numero = digitos.slice(2);
    let telefone = ddd ? `(${ddd}` : "";

    if (ddd.length === 2) {
      telefone += ")";
    }
    if (numero.length > 0) {
      telefone += ` ${numero.slice(0, 1)}`;
    }
    if (numero.length > 1) {
      telefone += ` ${numero.slice(1, 5)}`;
    }
    if (numero.length > 5) {
      telefone += `-${numero.slice(5, 9)}`;
    }

    campoTelefone.value = telefone;
  };

  campoTelefone.addEventListener("input", formatarTelefone);
  campoTelefone.addEventListener("change", formatarTelefone);
  formatarTelefone();
}
