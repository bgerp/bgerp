<?php
/**
 *
 * This software is distributed under the GNU GPL v3.0 license.
 *
 * @author    Gemorroj
 * @copyright 2012 http://wapinet.ru
 * @license   http://www.gnu.org/licenses/gpl-3.0.txt
 * @link      https://github.com/Gemorroj/Archive_7z
 * @version   0.1 alpha
 *
 */
require_once __DIR__ . '/Exception.php';
require_once __DIR__ . '/Entry.php';

class Archive_7z
{
    /**
     * Overwrite All existing files
     *
     * @const string
     */
    const OVERWRITE_MODE_A = '-aoa';
    
    
    /**
     * Skip extracting of existing files
     *
     * @const string
     */
    const OVERWRITE_MODE_S = '-aos';
    
    
    /**
     * aUto rename extracting file (for example, name.txt will be renamed to name_1.txt)
     *
     * @const string
     */
    const OVERWRITE_MODE_U = '-aou';
    
    
    /**
     * auto rename existing file (for example, name.txt will be renamed to name_1.txt)
     *
     * @const string
     */
    const OVERWRITE_MODE_T = '-aot';


    /**
     * @var string
     */
    private $cli;


    /**
     * @var string
     */
    private $filename;


    /**
     * @var string
     */
    private $password;


    /**
     * @var string
     */
    private $outputDirectory = './';


    /**
     * @var string
     */
    private $overwriteMode = self::OVERWRITE_MODE_A;


    private $headToken = '----------';
    private $listToken = '';


    /**
     * @param string $filename 7z archive filename
     *
     * @throws Archive_7z_Exception
     */
    public function __construct($filename)
    {
        $cli = archive_Setup::get_ARCHIVE_7Z_PATH();

        $this->setFilename($filename)->setCli($cli);
    }


    /**
     * @param string $path
     *
     * @throws Archive_7z_Exception
     * @return Archive_7z
     */
    public function setCli($path)
    {
        if($path == '7z') {
           $this->cli = $path;
        } else {
            $path = str_replace('\\', '/', trim($path, '"'));

            $this->cli = $path;
        
            if (!$this->cli || (is_executable($this->cli) === false)) {

                throw new Archive_7z_Exception('Cli is not available-' . $this->cli . '-' . $path);
            }
        }
  
        return $this;
    }


    /**
     * @param string $filename
     *
     * @throws Archive_7z_Exception
     * @return Archive_7z
     */
    public function setFilename($filename)
    {
        $this->filename = realpath($filename);

        if (is_readable($this->filename) === false) {
            throw new Archive_7z_Exception('Filename is not available');
        }

        return $this;
    }


    /**
     * @param string $directory
     *
     * @throws Archive_7z_Exception
     * @return Archive_7z
     */
    public function setOutputDirectory($directory = './')
    {
        $this->outputDirectory = realpath($directory);

        if (is_writable($this->outputDirectory) === false) {
            throw new Archive_7z_Exception('Output directory is not available');
        }

        return $this;
    }


    /**
     * @param string $password
     *
     * @throws Archive_7z_Exception
     * @return Archive_7z
     */
    public function setPassword($password)
    {
        $this->password = $password;

        return $this;
    }


    /**
     * @param string $mode
     *
     * @throws Archive_7z_Exception
     * @return Archive_7z
     */
    public function setOverwriteMode($mode = Archive_7z::OVERWRITE_MODE_A)
    {
        $this->overwriteMode = $mode;

        if (in_array(
            $this->overwriteMode,
            array(
                self::OVERWRITE_MODE_A,
                self::OVERWRITE_MODE_S,
                self::OVERWRITE_MODE_T,
                self::OVERWRITE_MODE_U
            )
        ) === false
        ) {
            throw new Archive_7z_Exception('Overwrite mode is not available');
        }

        return $this;
    }


    /**
     * @return string
     */
    public function getCli()
    {
        return $this->cli;
    }


    /**
     * @return string
     */
    public function getFilename()
    {
        return $this->filename;
    }


    /**
     * @return string
     */
    public function getOutputDirectory()
    {
        return $this->outputDirectory;
    }


    /**
     * @return string
     */
    public function getPassword()
    {
        return $this->password;
    }


    /**
     * @return string
     */
    public function getOverwriteMode()
    {
        return $this->overwriteMode;
    }


    /** Run literal arguments, including passwords and Unicode member names, without a shell. */
    private function run($action, $options, $member = null)
    {
        $args = array_merge(array($this->cli, $action, '-sccUTF-8', '-spd'), $options);
        if ($this->password !== null) $args[] = '-p' . $this->password;
        $args[] = '--';
        $args[] = $this->filename;
        if ($member !== null) $args[] = $member;

        $errors = tmpfile();
        if (!$errors) throw new Archive_7z_Exception('Cannot open temporary 7-Zip diagnostics.');
        try {
            $env = null;
            if (PHP_OS_FAMILY !== 'Windows') $env = array_merge(getenv(), array('LANG' => 'en_US.UTF-8', 'LC_ALL' => 'en_US.UTF-8'));
            $process = proc_open($args, array(array('pipe', 'r'), array('pipe', 'w'), $errors), $pipes, null, $env, array('bypass_shell' => true, 'binary_pipes' => true));
            if (!is_resource($process)) throw new Archive_7z_Exception('Cannot start 7-Zip.');
            fclose($pipes[0]);
            $output = stream_get_contents($pipes[1]);
            fclose($pipes[1]);
            $code = proc_close($process);
            if ($code !== 0 || $output === false) {
                rewind($errors);
                $reason = trim((string) fread($errors, 512));
                // With closed stdin some versions only print the password prompt on stdout.
                $prompted = !in_array('-so', $options, true) && preg_match('/^Enter password(?: \(will not be echoed\))?:/mi', (string) $output);
                $kind = Archive_7z_Exception::classify($reason, $prompted);
                if (strlen((string) $this->password)) $reason = str_replace($this->password, '[redacted]', $reason);
                $error = new Archive_7z_Exception("7-Zip exit {$code}: {$reason}", $code);
                $error->reason = $kind;
                throw $error;
            }

            return $output;
        } finally {
            fclose($errors);
        }
    }


    public function extract()
    {
        $this->run('x', array($this->overwriteMode, '-o' . $this->outputDirectory));
    }


    public function extractEntry($file)
    {
        $this->run('x', array($this->overwriteMode, '-o' . $this->outputDirectory), $file);
    }


    public function getContent($file)
    {
        return $this->run('x', array('-so'), $file);
    }


    public function getEntries()
    {
        $out = preg_split('/\r?\n/', $this->run('l', array('-slt')));
        $list = array();
        foreach ($this->parseEntries($out) as $v) {
            $entry = new Archive_7z_Entry($this, $v);
            // Diagnostic blocks (e.g. "Warnings: 1") are not archive entries.
            if ($entry->path !== null) {
                $list[] = $entry;
            }
        }

        return $list;
    }


    /**
     * @param array $output
     *
     * @return array
     */
    private function parseEntries(array $output)
    {
        $head = true;
        $list = array();
        $i = 0;

        foreach ($output as $value) {
            if ($value === $this->headToken) {
                $head = false;
                continue;
            }

            if ($head === true) {
                continue;
            }

            if ($value === $this->listToken) {
                $i++;
                continue;
            }

            $list[$i][] = $value;
        }

        return $list;
    }
}
