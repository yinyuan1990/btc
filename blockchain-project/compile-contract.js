const solc = require('solc');
const fs = require('fs');
const path = require('path');

const contractPath = path.join(__dirname, '..', 'OXPAYEscrow.sol');
const source = fs.readFileSync(contractPath, 'utf8');

const input = {
    language: 'Solidity',
    sources: {
        'OXPAYEscrow.sol': { content: source }
    },
    settings: {
        optimizer: { enabled: true, runs: 200 },
        outputSelection: {
            '*': {
                '*': ['abi', 'evm.bytecode.object']
            }
        }
    }
};

console.log('Compiling OXPAYEscrow.sol ...');
const output = JSON.parse(solc.compile(JSON.stringify(input)));

if (output.errors) {
    const fatal = output.errors.filter(e => e.severity === 'error');
    if (fatal.length) {
        fatal.forEach(e => console.error(e.formattedMessage));
        process.exit(1);
    }
    output.errors.filter(e => e.severity === 'warning').forEach(e =>
        console.warn('Warning:', e.message)
    );
}

const contract = output.contracts['OXPAYEscrow.sol']['OXPAYEscrow'];
const abi = contract.abi;
const bytecode = contract.evm.bytecode.object;

const buildDir = path.join(__dirname, 'build');
if (!fs.existsSync(buildDir)) fs.mkdirSync(buildDir);

fs.writeFileSync(path.join(buildDir, 'OXPAYEscrow.abi.json'), JSON.stringify(abi, null, 2));
fs.writeFileSync(path.join(buildDir, 'OXPAYEscrow.bin'), bytecode);

console.log('ABI  -> build/OXPAYEscrow.abi.json (' + abi.length + ' entries)');
console.log('BIN  -> build/OXPAYEscrow.bin (' + bytecode.length + ' hex chars = ' + (bytecode.length / 2) + ' bytes)');
console.log('Done.');
