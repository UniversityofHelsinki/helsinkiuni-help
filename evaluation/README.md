# LLM answer grader

grader.py grades given answers to questions using an LLM-as-a-judge approach via Azure OpenAI.
It compares given answers to ground truth answers for factual correctness, optionally fetching the answers from an external custom API.
Results are written to an output CSV file, and a summary of correct/incorrect answers is printed.
With default verbosity, the failing questions are printed, with "debug" level verbosity, all questions and answers are printed, along with a chain-of-though reasoning.

Tested with Python 3.13.5.

## Installation

Install the required dependencies:

```bash
pip install -r requirements.txt
```

Create a `.env` file with your configuration:

```env
AZURE_OPENAI_ENDPOINT="<endpoint URL>"
OPENAI_API_KEY=""
API_VERSION_GA="2024-12-01-preview"
MODEL="gpt-4.1"
ANSWER_API="<search API URL>"
```

## Usage

To grade answers, run e.g.:

```bash
python grader.py input.csv
```

To see arguments:

```bash
python grader.py --help
```
