const { execFileSync } = require("node:child_process");
const path = require("node:path");

const repoRoot = path.resolve(__dirname, "../..");
const project = "oe-mod-soap-e2e";
const patient = "991781001";
const encounter = "991781101";

function runSeedCommand(command) {
  const output = execFileSync(
    "docker",
    [
      "compose",
      "--project-name",
      project,
      "--file",
      "compose.yaml",
      "--file",
      "compose.e2e.yaml",
      "exec",
      "-T",
      "--user",
      "apache",
      "openemr",
      "php",
      "/module-source/tests/Integration/seed.php",
      command,
      patient,
      encounter,
    ],
    {
      cwd: repoRoot,
      encoding: "utf8",
      env: { ...process.env, OE_SOAP_IT_COMPOSE_PROJECT: project },
      stdio: ["ignore", "pipe", "pipe"],
    },
  );
  return output.trim();
}

function soapCounts() {
  return JSON.parse(runSeedCommand("soap-count"));
}

function soapRows() {
  return JSON.parse(runSeedCommand("soap-rows"));
}

function soapRowIds() {
  return JSON.parse(runSeedCommand("soap-row-ids"));
}

function cleanupSoapRows() {
  runSeedCommand("cleanup-soap");
}

module.exports = { cleanupSoapRows, soapCounts, soapRows, soapRowIds };
